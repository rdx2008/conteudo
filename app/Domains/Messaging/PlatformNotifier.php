<?php

namespace App\Domains\Messaging;

use App\Enums\InvoiceStatus;
use App\Models\MessageLog;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Avisos da agência (escopo P13), pelo WhatsApp da agência e por e-mail.
 *
 * Para a profissional: mensalidade gerada, vence em 3 dias, vence amanhã,
 * em atraso, conta suspensa e reativada. Para o admin: mensalidade paga.
 * Cada aviso sai uma vez por fatura (ou por mudança de status).
 * Nunca lança: aviso que falha não pode travar a cobrança.
 */
final class PlatformNotifier
{
    public function __construct(private readonly Messenger $messenger) {}

    public function invoiceCreated(PlatformInvoice $invoice): void
    {
        if ($invoice->total_cents > 0 && $invoice->status->isPayable()) {
            $this->invoice($invoice, 'platform.invoice_created');
        }
    }

    /** 3 ou 1 dia antes do vencimento. */
    public function invoiceDueSoon(PlatformInvoice $invoice, int $days): void
    {
        if ($invoice->status === InvoiceStatus::Open && in_array($days, [1, 3], true)) {
            $this->invoice($invoice, 'platform.invoice_due_'.$days);
        }
    }

    public function invoiceOverdue(PlatformInvoice $invoice): void
    {
        $this->invoice($invoice, 'platform.invoice_overdue');
    }

    public function suspended(Tenant $tenant): void
    {
        $this->toProfessional($tenant, 'platform.suspended', $tenant->url('/painel/assinatura'), $this->tenantVars($tenant));
    }

    public function reactivated(Tenant $tenant): void
    {
        $this->toProfessional($tenant, 'platform.reactivated', $tenant->url('/painel'), $this->tenantVars($tenant));
    }

    /** @param  array<string, string|int>  $stats */
    public function monthlyReport(Tenant $tenant, array $stats): void
    {
        $this->toProfessional($tenant, 'platform.monthly_report', $tenant->url('/painel'), [...$this->tenantVars($tenant), ...$stats]);
    }

    public function paymentReceived(PlatformInvoice $invoice): void
    {
        $this->safely(function () use ($invoice): void {
            $invoice->loadMissing('tenant');
            $vars = $this->invoiceVars($invoice);
            $event = 'platform.payment_received.admin';

            if ($this->messenger->alreadySent($invoice, $event, 'admin')) {
                return;
            }

            $body = Templates::render(Templates::body($event, false), $vars);
            $subject = Templates::render(Templates::subject($event), $vars);
            $phone = config('platform.admin_whatsapp');
            $instance = WhatsAppInstances::platformInstance();

            // WhatsApp do admin, se configurado; e-mail para cada super admin.
            if (is_string($phone) && $phone !== '' && $instance !== null) {
                $this->messenger->deliver(new Outgoing($event, 'admin', $body, $subject, phone: $phone, instance: $instance, subject: $invoice));
            }

            User::query()->where('is_super_admin', true)->pluck('email')->each(
                fn (string $email) => $this->messenger->deliver(new Outgoing($event, 'admin', $body, $subject, email: $email, subject: $invoice)),
            );
        });
    }

    private function invoice(PlatformInvoice $invoice, string $event): void
    {
        $invoice->loadMissing('tenant');
        $this->toProfessional($invoice->tenant, $event, $invoice->payUrl(), $this->invoiceVars($invoice), $invoice);
    }

    /** @param  array<string, string|int>  $vars */
    private function toProfessional(Tenant $tenant, string $event, string $link, array $vars, ?Model $subject = null): void
    {
        $this->safely(function () use ($tenant, $event, $link, $vars, $subject): void {
            $subject ??= $tenant;

            // Avisos de status repetem se o status repetir (ex.: suspensa de novo
            // meses depois); a trava é só contra a mesma ocasião no mesmo dia.
            $duplicate = $subject instanceof PlatformInvoice
                ? $this->messenger->alreadySent($subject, $event, 'professional')
                : $this->sentToday($tenant, $event);

            if ($duplicate) {
                return;
            }

            $vars['link'] = $link;

            $this->messenger->deliver(new Outgoing(
                event: $event,
                audience: 'professional',
                body: Templates::render(Templates::body($event, false), $vars),
                subjectLine: Templates::render(Templates::subject($event), $vars),
                tenantId: $tenant->id,
                phone: $tenant->whatsapp,
                email: $tenant->loadMissing('owner')->owner?->email,
                instance: WhatsAppInstances::platformInstance(),
                actionUrl: $link,
                subject: $subject instanceof PlatformInvoice ? $subject : null,
            ));
        });
    }

    private function sentToday(Tenant $tenant, string $event): bool
    {
        return MessageLog::query()
            ->where('tenant_id', $tenant->id)
            ->where('event', $event)
            ->where('created_at', '>=', CarbonImmutable::now()->subDay())
            ->whereIn('status', ['queued', 'sent'])
            ->exists();
    }

    /** @return array<string, string> */
    private function tenantVars(Tenant $tenant): array
    {
        return ['nome' => $tenant->name];
    }

    /** @return array<string, string> */
    private function invoiceVars(PlatformInvoice $invoice): array
    {
        return [
            'nome' => $invoice->tenant->name,
            'numero' => $invoice->number,
            'valor' => Money::brl($invoice->total_cents),
            'vencimento' => $invoice->due_date->format('d/m/Y'),
            'carencia' => (string) config('platform.billing.grace_days'),
        ];
    }

    private function safely(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
