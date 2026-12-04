<?php

namespace App\Http\Presenters;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\BookingStatusHistory;

/**
 * Formato do agendamento entregue às telas. Datas já no fuso da
 * profissional: o navegador não precisa saber converter.
 */
final class BookingPresenter
{
    /** @return array<string, mixed> */
    public static function summary(Booking $booking, string $tz): array
    {
        $start = $booking->starts_at->copy()->setTimezone($tz);
        $end = $booking->ends_at->copy()->setTimezone($tz);

        return [
            'id' => $booking->id,
            'date' => $start->toDateString(),
            'dateLabel' => $start->translatedFormat('D, d/m'),
            'start' => $start->format('H:i'),
            'end' => $end->format('H:i'),
            'durationMinutes' => $booking->durationMinutes(),
            'status' => $booking->status->value,
            'statusLabel' => $booking->status->label(),
            'tone' => $booking->status->tone(),
            'isActive' => $booking->status->occupiesSlot(),
            'paymentStatus' => $booking->payment_status->value,
            'paymentLabel' => self::paymentLabel($booking),
            'isCovered' => $booking->isCovered(),
            'priceCents' => $booking->price_cents,
            'paidCents' => $booking->paid_cents,
            'creditMinutesUsed' => $booking->credit_minutes_used,
            'source' => $booking->source->label(),
            // Presença confirmada pelo link do lembrete (só conta enquanto confirmado).
            'clientConfirmed' => $booking->confirmed_by_client_at !== null && $booking->status === BookingStatus::Confirmed,
            'customer' => [
                'id' => $booking->customer->id,
                'name' => $booking->customer->name,
                'phone' => $booking->customer->phone,
                'email' => $booking->customer->email,
            ],
            'service' => [
                'id' => $booking->service->id,
                'name' => $booking->service->name,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Booking $booking, string $tz): array
    {
        $proposed = $booking->proposed_starts_at?->copy()->setTimezone($tz);

        return [
            ...self::summary($booking, $tz),
            'notes' => $booking->notes,
            'cancelReason' => $booking->cancel_reason,
            'rescheduleCount' => $booking->reschedule_count,
            'paymentDueAt' => $booking->payment_due_at?->copy()->setTimezone($tz)->format('d/m H:i'),
            'proposedAt' => $proposed?->format('d/m/Y H:i'),
            'manageUrl' => route('booking.manage', ['token' => $booking->manage_token]),
            'hasStarted' => $booking->starts_at->isPast(),
            'actions' => self::actions($booking),
            'history' => $booking->history->map(fn (BookingStatusHistory $h): array => [
                'at' => $h->created_at->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                'to' => BookingStatus::tryFrom($h->to)?->label() ?? $h->to,
                'note' => $h->note,
                'actor' => $h->actor?->name,
            ])->all(),
        ];
    }

    private static function paymentLabel(Booking $booking): string
    {
        return match (true) {
            $booking->payment_status === PaymentStatus::Paid => PaymentStatus::Paid->label(),
            $booking->price_cents === 0 => 'Gratuito',
            $booking->credit_minutes_used >= $booking->durationMinutes() => 'Coberto por crédito',
            $booking->paid_cents > 0 => 'Sinal de R$ '.number_format($booking->paid_cents / 100, 2, ',', '.').' pago · falta R$ '
                .number_format(($booking->price_cents - $booking->paid_cents) / 100, 2, ',', '.'),
            default => PaymentStatus::Unpaid->label(),
        };
    }

    /**
     * Ações que fazem sentido no estado atual. A regra final continua no
     * BookingService; isto só decide quais botões aparecem.
     *
     * @return list<string>
     */
    private static function actions(Booking $booking): array
    {
        $started = $booking->starts_at->isPast();

        return array_values(array_filter([
            $booking->status === BookingStatus::Pending ? 'approve' : null,
            $booking->status === BookingStatus::Pending ? 'reject' : null,
            in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed], true) ? 'propose' : null,
            in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::PendingPayment], true) ? 'reschedule' : null,
            $booking->status->occupiesSlot() && ! $booking->isCovered() ? 'mark-paid' : null,
            $booking->status === BookingStatus::Confirmed && $started ? 'complete' : null,
            $booking->status === BookingStatus::Confirmed && $started ? 'no-show' : null,
            $booking->status->occupiesSlot() ? 'cancel' : null,
        ]));
    }
}
