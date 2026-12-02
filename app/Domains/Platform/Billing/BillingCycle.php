<?php

namespace App\Domains\Platform\Billing;

use App\Domains\Messaging\PlatformNotifier;
use App\Domains\Platform\TenantLifecycle;
use App\Enums\InvoiceStatus;
use App\Enums\TenantStatus;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Closure;
use Throwable;

/**
 * Rotina diária da mensalidade (escopo P4), na ordem do legado:
 *
 * 1. Fatura vencida → inadimplente (módulos continuam: carência).
 * 2. Vencida há mais que a carência → suspensa (módulos e site saem do ar).
 * 3. Cancelamento pedido para o fim do período → cancelada.
 * 4. Gera a fatura do próximo ciclo N dias antes do vencimento.
 * 5. Cadastro que nunca pagou → cancelado.
 * 6. Lembretes de vencimento: 3 dias e 1 dia antes (escopo P13).
 *
 * Cada profissional roda isolada: a falha de uma não trava as outras.
 */
final class BillingCycle
{
    /** @var array{overdue: int, suspended: int, canceled: int, invoiced: int, abandoned: int, reminded: int, errors: int} */
    private array $totals = ['overdue' => 0, 'suspended' => 0, 'canceled' => 0, 'invoiced' => 0, 'abandoned' => 0, 'reminded' => 0, 'errors' => 0];

    public function __construct(
        private readonly PlatformBilling $billing,
        private readonly TenantLifecycle $lifecycle,
        private readonly PlatformNotifier $notifier,
    ) {}

    /** @return array{overdue: int, suspended: int, canceled: int, invoiced: int, abandoned: int, reminded: int, errors: int} */
    public function run(?CarbonImmutable $today = null): array
    {
        // Datas de cobrança seguem o calendário brasileiro, não o UTC.
        $today ??= CarbonImmutable::today((string) config('platform.default_timezone'));
        $grace = (int) config('platform.billing.grace_days');
        $lead = (int) config('platform.billing.lead_days');
        $abandon = (int) config('platform.billing.abandon_days');

        // 1. Vencidas.
        PlatformInvoice::query()
            ->subscription()
            ->with('tenant')
            ->where('status', InvoiceStatus::Open)
            ->whereDate('due_date', '<', $today->toDateString())
            ->each(fn (PlatformInvoice $invoice) => $this->isolated(function () use ($invoice): void {
                $invoice->forceFill(['status' => InvoiceStatus::Overdue])->save();
                $this->lifecycle->markOverdue($invoice->tenant, 'Fatura '.$invoice->number.' vencida');
                $this->notifier->invoiceOverdue($invoice);
                $this->totals['overdue']++;
            }));

        // 2. Carência esgotada.
        PlatformInvoice::query()
            ->subscription()
            ->with('tenant')
            ->where('status', InvoiceStatus::Overdue)
            ->whereDate('due_date', '<', $today->subDays($grace)->toDateString())
            ->each(fn (PlatformInvoice $invoice) => $this->isolated(function () use ($invoice): void {
                if (in_array($invoice->tenant->status, [TenantStatus::Active, TenantStatus::Overdue], true)) {
                    $this->lifecycle->suspend($invoice->tenant, 'Fatura '.$invoice->number.' em atraso além da carência');
                    $this->totals['suspended']++;
                }
            }));

        // 3. Cancelamento no fim do período.
        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue])
            ->where('cancel_at_period_end', true)
            ->whereDate('next_charge_date', '<=', $today->toDateString())
            ->each(fn (Tenant $tenant) => $this->isolated(function () use ($tenant): void {
                $this->lifecycle->cancel($tenant, 'Cancelamento pedido para o fim do período');
                $this->totals['canceled']++;
            }));

        // 4. Próximas faturas.
        Tenant::query()
            ->with('plan')
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue])
            ->where('cancel_at_period_end', false)
            ->whereNotNull('next_charge_date')
            ->whereDate('next_charge_date', '<=', $today->addDays($lead)->toDateString())
            ->each(fn (Tenant $tenant) => $this->isolated(function () use ($tenant): void {
                $invoice = $this->billing->invoiceFor($tenant, CarbonImmutable::instance($tenant->next_charge_date ?? CarbonImmutable::today()));

                if ($invoice->wasRecentlyCreated) {
                    $this->totals['invoiced']++;
                }
            }));

        // 5. Cadastros abandonados.
        Tenant::query()
            ->where('status', TenantStatus::Pending)
            ->where('created_at', '<', $today->subDays($abandon))
            ->each(fn (Tenant $tenant) => $this->isolated(function () use ($tenant): void {
                $this->lifecycle->cancel($tenant, 'Cadastro sem pagamento');
                $this->totals['abandoned']++;
            }));

        // 6. Lembretes de vencimento.
        foreach ([3, 1] as $days) {
            PlatformInvoice::query()
                ->subscription()
                ->with('tenant')
                ->where('status', InvoiceStatus::Open)
                ->where('total_cents', '>', 0)
                ->whereDate('due_date', $today->addDays($days)->toDateString())
                ->each(fn (PlatformInvoice $invoice) => $this->isolated(function () use ($invoice, $days): void {
                    $this->notifier->invoiceDueSoon($invoice, $days);
                    $this->totals['reminded']++;
                }));
        }

        return $this->totals;
    }

    private function isolated(Closure $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            $this->totals['errors']++;
            report($e);
        }
    }
}
