<?php

namespace App\Http\Controllers\Webhooks;

use App\Domains\Platform\Billing\PlatformAsaas;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Enums\ChargeStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PlatformInvoice;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * POST /webhooks/asaas/platform: avisos da conta Asaas da AGÊNCIA
 * (mensalidades). Autenticado pelo ASAAS_PLATFORM_WEBHOOK_TOKEN.
 * Idempotente pelo id do evento; erros ficam no evento, sem travar a fila.
 */
final class AsaasPlatformWebhookController extends Controller
{
    public function __invoke(Request $request, PlatformAsaas $asaas, PlatformBilling $billing): JsonResponse
    {
        $expected = $asaas->webhookToken();
        $given = (string) $request->header('asaas-access-token', '');

        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['ok' => false], 401);
        }

        $payload = $request->json()->all();
        $eventId = is_string($payload['id'] ?? null) ? $payload['id'] : sha1((string) json_encode($payload));
        $event = is_string($payload['event'] ?? null) ? $payload['event'] : null;

        try {
            $record = WebhookEvent::query()->create([
                'provider' => 'asaas:platform',
                'external_id' => $eventId,
                'event' => $event,
                'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true]);
        }

        try {
            $record->error = $this->process($event, $payload, $billing);
        } catch (Throwable $e) {
            report($e);
            $record->error = mb_substr($e->getMessage(), 0, 255);
        }

        $record->processed_at = now();
        $record->save();

        return response()->json(['ok' => true]);
    }

    /** @param  array<string, mixed>  $payload */
    private function process(?string $event, array $payload, PlatformBilling $billing): ?string
    {
        $charge = $payload['payment'] ?? null;

        if (! is_array($charge) || ! is_string($charge['id'] ?? null)) {
            return 'Evento sem cobrança.';
        }

        $payment = Payment::query()
            ->where('gateway', 'asaas')
            ->where('gateway_charge_id', $charge['id'])
            ->whereHasMorph('payable', [PlatformInvoice::class], fn (Builder $q) => $q)
            ->first();

        $invoice = $payment?->payable;

        if ($payment === null || ! $invoice instanceof PlatformInvoice) {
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
            $billing->markPaid($invoice, $payment, $charge);

            return null;
        }

        if ($payment->status !== ChargeStatus::Paid || $status === ChargeStatus::Refunded) {
            $payment->forceFill(['status' => $status])->save();
        }

        return null;
    }
}
