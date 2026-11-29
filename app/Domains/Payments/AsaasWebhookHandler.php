<?php

namespace App\Domains\Payments;

use App\Enums\ChargeStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Avisos do Asaas da profissional. Precisa rodar com o tenant no contexto
 * (CurrentTenant::run): a cobrança só é encontrada se o pedido for dela.
 *
 * Idempotente pelo id do evento. Erros ficam gravados no evento em vez de
 * devolver falha ao Asaas: com envio sequencial, uma falha travaria a fila
 * de avisos da conta dela.
 */
final class AsaasWebhookHandler
{
    public function __construct(private readonly Checkout $checkout) {}

    /** @param  array<string, mixed>  $payload */
    public function handle(Tenant $tenant, array $payload): void
    {
        $eventId = is_string($payload['id'] ?? null) ? $payload['id'] : sha1((string) json_encode($payload));
        $event = is_string($payload['event'] ?? null) ? $payload['event'] : null;

        try {
            $record = WebhookEvent::query()->create([
                'provider' => 'asaas:tenant:'.$tenant->id,
                'external_id' => $eventId,
                'event' => $event,
                'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // Já recebido.
        }

        try {
            $record->error = $this->process($event, $payload);
        } catch (Throwable $e) {
            report($e);
            $record->error = mb_substr($e->getMessage(), 0, 255);
        }

        $record->processed_at = now();
        $record->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return string|null motivo, quando o aviso foi ignorado
     */
    private function process(?string $event, array $payload): ?string
    {
        $charge = $payload['payment'] ?? null;

        if (! is_array($charge) || ! is_string($charge['id'] ?? null)) {
            return 'Evento sem cobrança.';
        }

        $payment = Payment::query()
            ->where('gateway', 'asaas')
            ->where('gateway_charge_id', $charge['id'])
            // whereHasMorph aplica o escopo do tenant ao pedido: cobrança
            // de outra profissional não é encontrada.
            ->whereHasMorph('payable', [Order::class], fn (Builder $q) => $q)
            ->first();

        if ($payment === null) {
            return 'Cobrança não criada pela plataforma.';
        }

        $status = match ($event) {
            'PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED' => ChargeStatus::Paid,
            'PAYMENT_OVERDUE' => ChargeStatus::Overdue,
            'PAYMENT_DELETED' => ChargeStatus::Canceled,
            'PAYMENT_REFUNDED' => ChargeStatus::Refunded,
            default => ChargeStatus::fromAsaas((string) ($charge['status'] ?? '')),
        };

        if ($status === ChargeStatus::Paid) {
            $this->checkout->markPaid($payment, $charge);

            return null;
        }

        $this->checkout->updateStatus($payment, $status);

        return null;
    }
}
