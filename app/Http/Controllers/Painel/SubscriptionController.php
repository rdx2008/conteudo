<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Platform\AddOns;
use App\Domains\Platform\Referrals;
use App\Enums\InvoiceStatus;
use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Models\PlatformInvoice;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assinatura da profissional (escopo P11). Fica dentro do /painel, onde
 * ela já está logada: continua acessível com a conta suspensa, para ela
 * conseguir pagar e voltar.
 */
final class SubscriptionController extends Controller
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();

        $invoices = PlatformInvoice::query()
            ->where('tenant_id', $tenant->id)
            ->latest('due_date')
            ->limit(24)
            ->get();

        $due = $invoices->first(fn (PlatformInvoice $i): bool => $i->isSubscription() && $i->status->isPayable());

        return Inertia::render('Painel/Subscription/Index', [
            'subscription' => [
                'status' => $tenant->status->value,
                'statusLabel' => $tenant->status->label(),
                'plan' => $tenant->plan?->name,
                'priceCents' => $tenant->plan?->monthly_price_cents,
                'nextChargeDate' => $tenant->next_charge_date?->format('d/m/Y'),
                'cancelAtPeriodEnd' => $tenant->cancel_at_period_end,
                'canCancel' => in_array($tenant->status, [TenantStatus::Active, TenantStatus::Overdue], true),
                'graceDays' => (int) config('platform.billing.grace_days'),
                'addonsCents' => app(AddOns::class)->monthlyCents($tenant),
            ],
            'due' => $due === null ? null : [
                'number' => $due->number,
                'totalCents' => $due->total_cents,
                'dueDate' => $due->due_date->format('d/m/Y'),
                'status' => $due->status->value,
                'statusLabel' => $due->status->label(),
                'payUrl' => $due->payUrl(),
            ],
            'referral' => app(Referrals::class)->summary($tenant),
            'invoices' => $invoices->map(fn (PlatformInvoice $i): array => [
                'id' => $i->id,
                'number' => $i->number,
                'period' => $i->period_start->format('d/m').' a '.$i->period_end->format('d/m/Y'),
                'dueDate' => $i->due_date->format('d/m/Y'),
                'totalCents' => $i->total_cents,
                'status' => $i->status->value,
                'statusLabel' => $i->status->label(),
                'paidAt' => $i->paid_at?->copy()->setTimezone($tenant->timezone)->format('d/m/Y'),
                'payUrl' => $i->status->isPayable() ? $i->payUrl() : null,
            ])->all(),
        ]);
    }

    /** Pede o cancelamento para o fim do período já pago. */
    public function cancel(): RedirectResponse
    {
        $tenant = $this->current->getOrFail();

        if (! in_array($tenant->status, [TenantStatus::Active, TenantStatus::Overdue], true)) {
            return back()->with('error', 'Não é possível cancelar no estado atual da conta.');
        }

        $tenant->forceFill(['cancel_at_period_end' => true])->save();

        // A fatura do próximo ciclo, se já foi gerada, deixa de valer e o
        // crédito de indicação que ela usou volta para a conta.
        PlatformInvoice::query()
            ->subscription()
            ->where('tenant_id', $tenant->id)
            ->where('status', InvoiceStatus::Open)
            ->whereDate('due_date', '>=', $tenant->next_charge_date?->toDateString() ?? now()->toDateString())
            ->get()
            ->each(function (PlatformInvoice $invoice): void {
                $invoice->forceFill(['status' => InvoiceStatus::Canceled])->save();
                app(Referrals::class)->restoreCredit($invoice);
            });

        return back()->with('success', 'Cancelamento agendado. Você usa a plataforma até '.$tenant->next_charge_date?->format('d/m/Y').'.');
    }

    public function resume(): RedirectResponse
    {
        $tenant = $this->current->getOrFail();
        $tenant->forceFill(['cancel_at_period_end' => false])->save();

        return back()->with('success', 'Cancelamento desfeito. A assinatura continua normalmente.');
    }
}
