<?php

namespace App\Domains\Payments;

use App\Domains\Monetization\Fulfillment;
use App\Domains\Payments\Asaas\AsaasException;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Wallet;
use App\Enums\ChargeStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\WalletEntryType;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Support\Cpf;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checkout próprio (escopo T9). Substitui o WooCommerce.
 *
 * Pedido → cobrança no Asaas da profissional → webhook confirma → efeito
 * do item (o agendamento fica pago). Pagamento que chega depois de o
 * agendamento ter sido encerrado vira crédito: o dinheiro nunca some.
 */
final class Checkout
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly TenantPayments $payments,
        private readonly BookingService $bookings,
        private readonly Wallet $wallet,
    ) {}

    /** O site pode oferecer pagamento online agora? */
    public function isAvailable(): bool
    {
        return $this->payments->settings()->canCharge();
    }

    /** @return list<PaymentMethod> */
    public function enabledMethods(): array
    {
        $settings = $this->payments->settings();

        return array_values(array_filter([
            $settings->pix_enabled ? PaymentMethod::Pix : null,
            $settings->card_enabled ? PaymentMethod::CreditCard : null,
        ]));
    }

    /**
     * Pedido aberto do agendamento, ou um novo com o valor que falta.
     * Com $deposit, o pedido é só do sinal (opcional, ligado pela
     * profissional). Pedido aberto de outro valor é cancelado antes.
     *
     * @throws CheckoutException
     */
    public function orderForBooking(Booking $booking, bool $deposit = false): Order
    {
        if (! $booking->status->occupiesSlot() || $booking->isCovered()) {
            throw new CheckoutException('Este agendamento não tem valor a pagar.');
        }

        $remaining = $booking->price_cents - $booking->paid_cents;
        $amount = $remaining;

        if ($deposit) {
            $settings = SchedulingSettings::for($this->current->getOrFail());

            if (! $settings->depositEnabled() || $booking->paid_cents > 0) {
                throw new CheckoutException('O sinal não está disponível para este agendamento.');
            }

            $amount = min($remaining, $booking->depositCents($settings->depositPercent()));
        }

        if ($amount <= 0) {
            throw new CheckoutException('Este agendamento não tem valor a pagar.');
        }

        $open = Order::query()
            ->where('status', OrderStatus::Open)
            ->whereHas('items', fn ($q) => $q->where('purchasable_type', 'booking')->where('purchasable_id', $booking->id))
            ->latest('id')
            ->get();

        foreach ($open as $existing) {
            if ($existing->total_cents === $amount) {
                return $existing;
            }

            // Trocou de "sinal" para "tudo" (ou o contrário): a cobrança
            // antiga sai do ar para não pagar as duas.
            $existing->forceFill(['status' => OrderStatus::Canceled])->save();
            $this->cancelPendingCharges($existing);
        }

        $tz = $this->current->getOrFail()->timezone;

        return DB::transaction(function () use ($booking, $amount, $tz, $deposit): Order {
            $order = Order::query()->create([
                'customer_id' => $booking->customer_id,
                'status' => OrderStatus::Open,
                'total_cents' => $amount,
                'expires_at' => $booking->payment_due_at ?? $booking->starts_at,
            ]);

            $order->items()->create([
                'purchasable_type' => 'booking',
                'purchasable_id' => $booking->id,
                'description' => sprintf(
                    '%s%s em %s',
                    $deposit ? 'Sinal · ' : '',
                    $booking->service->name,
                    $booking->starts_at->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                ),
                'quantity' => 1,
                'amount_cents' => $amount,
                'meta' => $deposit ? ['deposit' => true] : null,
            ]);

            return $order;
        });
    }

    /**
     * Pedido de um produto (pacote, VIP ou pack). Reaproveita o pedido
     * aberto do mesmo cliente para o mesmo produto, para não acumular
     * cobranças se ele clicar em comprar duas vezes.
     *
     * @throws CheckoutException
     */
    public function orderForProduct(Customer $customer, string $type, Model $product, string $description, int $amountCents): Order
    {
        if (! in_array($type, Fulfillment::TYPES, true)) {
            throw new CheckoutException('Produto desconhecido.');
        }

        if ($amountCents <= 0) {
            throw new CheckoutException('Este produto não tem valor a pagar.');
        }

        $existing = Order::query()
            ->where('customer_id', $customer->id)
            ->where('status', OrderStatus::Open)
            ->where('total_cents', $amountCents)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', CarbonImmutable::now()->utc()))
            ->whereHas('items', fn ($q) => $q->where('purchasable_type', $type)->where('purchasable_id', $product->getKey()))
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($customer, $type, $product, $description, $amountCents): Order {
            $order = Order::query()->create([
                'customer_id' => $customer->id,
                'status' => OrderStatus::Open,
                'total_cents' => $amountCents,
                'expires_at' => CarbonImmutable::now()->addDay(),
            ]);

            $order->items()->create([
                'purchasable_type' => $type,
                'purchasable_id' => $product->getKey(),
                'description' => mb_substr($description, 0, 255),
                'quantity' => 1,
                'amount_cents' => $amountCents,
            ]);

            return $order;
        });
    }

    /**
     * Cria (ou reaproveita) a cobrança do método escolhido.
     *
     * @throws CheckoutException
     */
    public function start(Order $order, PaymentMethod $method, ?string $cpf = null, bool $foreign = false): Payment
    {
        if (! $order->isPayable()) {
            throw new CheckoutException('Este pedido não está mais aberto para pagamento.');
        }

        if (! $this->isAvailable() || ! in_array($method, $this->enabledMethods(), true)) {
            throw new CheckoutException('Esta forma de pagamento não está disponível. Fale com a profissional.');
        }

        $reusable = $order->payments()
            ->where('method', $method)
            ->where('status', ChargeStatus::Pending)
            ->where('amount_cents', $order->total_cents)
            ->latest('id')
            ->first();

        if ($reusable !== null) {
            return $reusable;
        }

        $customer = $order->customer;
        // Estrangeiro sem CPF: só no cartão e só com a opção ligada por ela.
        $foreign = $foreign && ($cpf === null || $cpf === '') && ! Cpf::isValid($customer->document);

        if ($foreign) {
            if (! $this->acceptsForeignPayers()) {
                throw new CheckoutException('Pagamento online sem CPF não está disponível. Fale com a profissional para pagar no atendimento.');
            }

            if ($method !== PaymentMethod::CreditCard) {
                throw new CheckoutException('Sem CPF, o pagamento online é só no cartão.');
            }
        } else {
            $this->rememberCpf($customer, $cpf);
        }

        try {
            $client = $this->payments->client();
            $customerId = $this->asaasCustomer($customer, $foreign);
            $tz = $this->current->getOrFail()->timezone;

            $charge = $client->createCharge(
                customerId: $customerId,
                billingType: $method->asaasBillingType(),
                amountCents: $order->total_cents,
                dueDate: CarbonImmutable::now($tz)->toDateString(),
                description: $this->payments->settings()->chargeDescription(
                    (string) $order->number,
                    $order->items()->pluck('description')->implode(' · '),
                ),
                externalReference: 'order:'.$order->id,
            );

            $qr = $method === PaymentMethod::Pix && isset($charge['id'])
                ? $client->pixQrCode((string) $charge['id'])
                : null;
        } catch (AsaasException $e) {
            $this->payments->reportFailure($e);

            throw new CheckoutException(match (true) {
                $e->isAuthError() => 'O pagamento online está indisponível no momento. Fale com a profissional.',
                // Conta sem a liberação de pagador estrangeiro no Asaas.
                $foreign => 'Pagamento online sem CPF não está disponível. Fale com a profissional para pagar no atendimento.',
                default => $e->getMessage(),
            });
        }

        return $order->payments()->create([
            'gateway' => 'asaas',
            'environment' => $client->environment->value,
            'gateway_charge_id' => (string) ($charge['id'] ?? ''),
            'method' => $method,
            'amount_cents' => $order->total_cents,
            'status' => ChargeStatus::fromAsaas((string) ($charge['status'] ?? 'PENDING')),
            'pix_qr' => $qr['encodedImage'] ?? null,
            'pix_copy_paste' => $qr['payload'] ?? null,
            'invoice_url' => isset($charge['invoiceUrl']) ? (string) $charge['invoiceUrl'] : null,
            'raw' => $charge,
        ]);
    }

    /**
     * Baixa de pagamento confirmado. Idempotente: o mesmo aviso duas vezes
     * não paga duas vezes.
     *
     * @param  array<string, mixed>  $raw
     */
    public function markPaid(Payment $payment, array $raw = []): void
    {
        $order = $payment->payable;

        if (! $order instanceof Order) {
            return;
        }

        DB::transaction(function () use ($payment, $order, $raw): void {
            // Relê com trava: dois webhooks simultâneos não passam juntos.
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ChargeStatus::Paid) {
                return;
            }

            $locked->forceFill([
                'status' => ChargeStatus::Paid,
                'paid_at' => CarbonImmutable::now(),
                'raw' => $raw !== [] ? $raw : $locked->raw,
            ])->save();

            // O pedido também: Pix e cartão pagos juntos não podem liberar o
            // mesmo pacote ou agendamento duas vezes.
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $wasOpen = $order->status === OrderStatus::Open;

            if ($wasOpen) {
                $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => CarbonImmutable::now()])->save();
            }

            $this->applyItems($order, $locked, ! $wasOpen);
        });

        $this->cancelOtherCharges($order, $payment);
    }

    /** Atualiza o estado de uma cobrança sem efeito no pedido. */
    public function updateStatus(Payment $payment, ChargeStatus $status): void
    {
        // Um aviso atrasado de "vencido" não desfaz um pagamento.
        if ($payment->status === ChargeStatus::Paid && $status !== ChargeStatus::Refunded) {
            return;
        }

        $payment->forceFill(['status' => $status])->save();
    }

    /**
     * Agendamento encerrado (expirou, cancelado, recusado): pedido aberto
     * cancelado e cobranças pendentes apagadas no Asaas, para o cliente
     * não pagar algo que não existe mais.
     */
    public function cancelForBooking(Booking $booking): void
    {
        $orders = Order::query()
            ->where('status', OrderStatus::Open)
            ->whereHas('items', fn ($q) => $q->where('purchasable_type', 'booking')->where('purchasable_id', $booking->id))
            ->get();

        foreach ($orders as $order) {
            $order->forceFill(['status' => OrderStatus::Canceled])->save();
            $this->cancelPendingCharges($order);
        }
    }

    /**
     * Efeito de cada item pago. Agendamento ativo fica pago; agendamento
     * encerrado (ou pago em dobro) vira crédito para o cliente.
     */
    private function applyItems(Order $order, Payment $payment, bool $orderWasClosed): void
    {
        foreach ($order->items as $item) {
            // Pacote, VIP e pack: cada um libera o seu efeito (idempotente).
            if (in_array($item->purchasable_type, Fulfillment::TYPES, true)) {
                app(Fulfillment::class)->apply($order, $item);

                continue;
            }

            if ($item->purchasable_type !== 'booking') {
                continue;
            }

            $booking = Booking::query()->with(['customer', 'service'])->lockForUpdate()->find($item->purchasable_id);

            if ($booking === null) {
                continue;
            }

            if (! $orderWasClosed && $booking->status->occupiesSlot() && ! $booking->isCovered()) {
                // Pagou só uma parte (sinal): soma ao que já foi pago.
                if ($item->amount_cents < $booking->price_cents - $booking->paid_cents) {
                    $this->bookings->registerPartialPayment($booking, $item->amount_cents);
                } else {
                    $this->bookings->markPaid($booking);
                }

                continue;
            }

            $this->creditInstead($booking, $item, $payment);
        }
    }

    private function creditInstead(Booking $booking, OrderItem $item, Payment $payment): void
    {
        $minutes = $booking->price_cents > 0
            ? (int) round($booking->durationMinutes() * min(1, $payment->amount_cents / $booking->price_cents))
            : 0;

        if ($minutes <= 0) {
            return;
        }

        $days = SchedulingSettings::for($this->current->getOrFail())->refundCreditValidityDays();

        $this->wallet->grant(
            customer: $booking->customer,
            minutes: $minutes,
            expiresAt: $days > 0 ? CarbonImmutable::now()->addDays($days) : null,
            sourceType: 'late_payment',
            type: WalletEntryType::Refund,
            note: 'Pagamento recebido com o agendamento #'.$booking->id.' já encerrado ou pago',
            sourceId: $payment->id,
            bookingId: $booking->id,
        );
    }

    private function cancelOtherCharges(Order $order, Payment $paid): void
    {
        $order->payments()
            ->whereKeyNot($paid->id)
            ->where('status', ChargeStatus::Pending)
            ->get()
            ->each(fn (Payment $p) => $this->cancelCharge($p));
    }

    private function cancelPendingCharges(Order $order): void
    {
        $order->payments()
            ->where('status', ChargeStatus::Pending)
            ->get()
            ->each(fn (Payment $p) => $this->cancelCharge($p));
    }

    private function cancelCharge(Payment $payment): void
    {
        try {
            if ($payment->gateway_charge_id) {
                $this->payments->client()->cancelCharge($payment->gateway_charge_id);
            }

            $payment->forceFill(['status' => ChargeStatus::Canceled])->save();
        } catch (Throwable $e) {
            // Já paga ou já apagada no Asaas: o webhook acerta o estado.
            report($e);
        }
    }

    private function rememberCpf(Customer $customer, ?string $cpf): void
    {
        if ($cpf === null || $cpf === '') {
            if (! Cpf::isValid($customer->document)) {
                throw new CheckoutException('Informe um CPF válido para gerar a cobrança.');
            }

            return;
        }

        if (! Cpf::isValid($cpf)) {
            throw new CheckoutException('CPF inválido. Confira os números.');
        }

        $digits = Cpf::digits($cpf);

        if ($customer->document !== $digits) {
            // CPF novo: o cliente no Asaas é recriado com o documento certo.
            $customer->forceFill(['document' => $digits, 'asaas_customer_id' => null])->save();
        }
    }

    /** Cliente na conta Asaas da profissional, criado uma vez e lembrado. */
    private function asaasCustomer(Customer $customer, bool $foreign = false): string
    {
        $existing = $customer->getAttribute('asaas_customer_id');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $id = $this->payments->client()->createCustomer([
            'name' => $customer->name,
            // Pagador estrangeiro do Asaas: sem CPF, o cartão pede os dados
            // do titular na página segura deles.
            'cpfCnpj' => $foreign ? null : (string) $customer->document,
            'foreignCustomer' => $foreign ? true : null,
            'email' => $customer->email,
            'mobilePhone' => $customer->phone !== null ? Cpf::digits($customer->phone) : null,
            'externalReference' => 'customer:'.$customer->id,
        ]);

        $customer->forceFill(['asaas_customer_id' => $id])->save();

        return $id;
    }

    /** Ela aceita cliente estrangeiro sem CPF (cartão na página do Asaas)? */
    public function acceptsForeignPayers(): bool
    {
        $settings = $this->payments->settings();

        return $settings->exists && $settings->foreign_payers && $settings->card_enabled;
    }

    /** Agendamento ainda pode receber pagamento online? Para os botões. */
    public function canPayBooking(Booking $booking): bool
    {
        return $this->isAvailable() && $booking->status->occupiesSlot() && ! $booking->isCovered();
    }
}
