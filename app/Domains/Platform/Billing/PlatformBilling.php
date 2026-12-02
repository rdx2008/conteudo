<?php

namespace App\Domains\Platform\Billing;

use App\Domains\Growth\Boosts;
use App\Domains\Messaging\PlatformNotifier;
use App\Domains\Payments\Asaas\AsaasException;
use App\Domains\Payments\CheckoutException;
use App\Domains\Platform\TenantLifecycle;
use App\Enums\ChargeStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\TenantStatus;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Support\Cpf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mensalidade da profissional (escopo P4), cobrada na conta Asaas da
 * agência. Uma fatura por ciclo mensal, paga por Pix ou cartão na página
 * segura do Asaas. Fatura paga reativa a profissional e avança o ciclo.
 */
final class PlatformBilling
{
    public function __construct(
        private readonly PlatformAsaas $asaas,
        private readonly TenantLifecycle $lifecycle,
    ) {}

    /**
     * Fatura do ciclo que vence em $dueDate. Idempotente: se já existe uma
     * (não cancelada) para essa data, devolve a mesma.
     */
    public function invoiceFor(Tenant $tenant, CarbonInterface $dueDate, ?Coupon $coupon = null): PlatformInvoice
    {
        $due = CarbonImmutable::instance($dueDate)->startOfDay();

        $existing = PlatformInvoice::query()
            ->subscription()
            ->where('tenant_id', $tenant->id)
            ->whereDate('due_date', $due->toDateString())
            ->where('status', '!=', InvoiceStatus::Canceled)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $plan = $tenant->plan;
        $subtotal = $plan->monthly_price_cents ?? 0;
        $discount = $coupon?->discountFor($subtotal) ?? 0;

        $invoice = DB::transaction(function () use ($tenant, $plan, $due, $subtotal, $discount, $coupon): PlatformInvoice {
            $invoice = PlatformInvoice::query()->create([
                'tenant_id' => $tenant->id,
                'period_start' => $due,
                'period_end' => $due->addMonthNoOverflow()->subDay(),
                'due_date' => $due,
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'total_cents' => $subtotal - $discount,
                'status' => InvoiceStatus::Open,
            ]);

            $invoice->items()->create([
                'description' => sprintf(
                    'Plano %s · %s a %s',
                    $plan->name ?? '—',
                    $due->format('d/m/Y'),
                    $due->addMonthNoOverflow()->subDay()->format('d/m/Y'),
                ),
                'amount_cents' => $subtotal,
            ]);

            if ($discount > 0) {
                $invoice->items()->create([
                    'description' => 'Cupom '.$coupon->code.' · '.$coupon->describe(),
                    'amount_cents' => -$discount,
                ]);
            }

            return $invoice;
        });

        // Cupom de 100%: nada a pagar.
        if ($invoice->total_cents === 0) {
            $this->markPaid($invoice);
        } else {
            DB::afterCommit(fn () => app(PlatformNotifier::class)->invoiceCreated($invoice));
        }

        return $invoice;
    }

    /**
     * Cobrança da fatura no Asaas da agência (Pix na página, cartão na
     * página segura do Asaas). Reaproveita a pendente do mesmo método.
     *
     * @throws CheckoutException
     */
    public function charge(PlatformInvoice $invoice, PaymentMethod $method): Payment
    {
        if (! $invoice->status->isPayable()) {
            throw new CheckoutException('Esta fatura não está aberta para pagamento.');
        }

        $reusable = $invoice->payments()
            ->where('method', $method)
            ->where('status', ChargeStatus::Pending)
            ->where('amount_cents', $invoice->total_cents)
            ->latest('id')
            ->first();

        if ($reusable !== null) {
            return $reusable;
        }

        $tenant = $invoice->tenant;

        try {
            $client = $this->asaas->client();

            if ($tenant->asaas_customer_id === null) {
                $owner = $tenant->owner;
                $id = $client->createCustomer([
                    'name' => $tenant->name,
                    'cpfCnpj' => (string) $tenant->document,
                    'email' => $owner?->email,
                    'mobilePhone' => $tenant->whatsapp !== null ? Cpf::digits($tenant->whatsapp) : null,
                    'externalReference' => 'tenant:'.$tenant->id,
                ]);
                $tenant->forceFill(['asaas_customer_id' => $id])->save();
            }

            $due = $invoice->due_date->isPast() ? CarbonImmutable::today() : CarbonImmutable::instance($invoice->due_date);

            $charge = $client->createCharge(
                customerId: (string) $tenant->asaas_customer_id,
                billingType: $method->asaasBillingType(),
                amountCents: $invoice->total_cents,
                dueDate: $due->toDateString(),
                description: ($invoice->isBoost() ? 'Destaque no diretório ' : 'Mensalidade ').$invoice->number.' · '.$tenant->name,
                externalReference: 'platform_invoice:'.$invoice->id,
            );

            $qr = $method === PaymentMethod::Pix && isset($charge['id'])
                ? $client->pixQrCode((string) $charge['id'])
                : null;
        } catch (AsaasException $e) {
            report($e);

            throw new CheckoutException($e->isAuthError()
                ? 'O pagamento está indisponível no momento. Fale com a agência.'
                : $e->getMessage());
        }

        return $invoice->payments()->create([
            'gateway' => 'asaas',
            'environment' => $client->environment->value,
            'gateway_charge_id' => (string) ($charge['id'] ?? ''),
            'method' => $method,
            'amount_cents' => $invoice->total_cents,
            'status' => ChargeStatus::fromAsaas((string) ($charge['status'] ?? 'PENDING')),
            'pix_qr' => $qr['encodedImage'] ?? null,
            'pix_copy_paste' => $qr['payload'] ?? null,
            'invoice_url' => isset($charge['invoiceUrl']) ? (string) $charge['invoiceUrl'] : null,
            'raw' => $charge,
        ]);
    }

    /**
     * Fatura paga: avança o ciclo e reativa a profissional. Idempotente.
     *
     * @param  array<string, mixed>  $raw
     */
    public function markPaid(PlatformInvoice $invoice, ?Payment $payment = null, array $raw = [], string $reason = 'Mensalidade paga'): void
    {
        $newlyPaid = false;
        $isBoost = false;

        DB::transaction(function () use ($invoice, $payment, $raw, $reason, &$newlyPaid, &$isBoost): void {
            $locked = PlatformInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($payment !== null && $payment->status !== ChargeStatus::Paid) {
                $payment->forceFill(['status' => ChargeStatus::Paid, 'paid_at' => CarbonImmutable::now(), 'raw' => $raw !== [] ? $raw : $payment->raw])->save();
            }

            if ($locked->status === InvoiceStatus::Paid) {
                return;
            }

            $locked->forceFill(['status' => InvoiceStatus::Paid, 'paid_at' => CarbonImmutable::now()])->save();
            $newlyPaid = true;

            // Destaque no diretório: liga o destaque e pronto, sem mexer
            // no ciclo nem no status da assinatura.
            if ($locked->isBoost()) {
                $isBoost = true;
                app(Boosts::class)->activate($locked);

                return;
            }

            $tenant = Tenant::query()->whereKey($locked->tenant_id)->lockForUpdate()->firstOrFail();

            // Próximo vencimento: um mês depois do que foi pago.
            $next = CarbonImmutable::instance($locked->due_date)->addMonthNoOverflow();

            if ($tenant->next_charge_date === null || $tenant->next_charge_date->lt($next)) {
                $tenant->forceFill(['next_charge_date' => $next])->save();
            }

            $stillOwing = PlatformInvoice::query()
                ->subscription()
                ->where('tenant_id', $tenant->id)
                ->where('status', InvoiceStatus::Overdue)
                ->exists();

            if (! $stillOwing && $tenant->status !== TenantStatus::Canceled) {
                $this->lifecycle->activate($tenant, $reason.' '.$locked->number);
            }
        });

        $this->cancelOtherCharges($invoice, $payment);

        if ($newlyPaid && ! $isBoost && $invoice->total_cents > 0) {
            DB::afterCommit(fn () => app(PlatformNotifier::class)->paymentReceived($invoice->refresh()));
        }
    }

    private function cancelOtherCharges(PlatformInvoice $invoice, ?Payment $paid): void
    {
        $invoice->payments()
            ->when($paid !== null, fn ($q) => $q->whereKeyNot($paid?->id))
            ->where('status', ChargeStatus::Pending)
            ->get()
            ->each(function (Payment $p): void {
                try {
                    if ($p->gateway_charge_id) {
                        $this->asaas->client()->cancelCharge($p->gateway_charge_id);
                    }
                    $p->forceFill(['status' => ChargeStatus::Canceled])->save();
                } catch (Throwable $e) {
                    report($e);
                }
            });
    }
}
