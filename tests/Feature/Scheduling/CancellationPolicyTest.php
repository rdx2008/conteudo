<?php

use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingException;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\WalletEntryType;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\WalletLot;

/*
| Critério de pronto da Fase 1: "cancelamento devolve crédito certo".
| Política padrão: 24h de antecedência, retenção de 40%.
*/
beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->tenant = agendaTenant();
    $this->service = Service::factory()->create(['duration_minutes' => 60, 'price_cents' => 15000]);
    $this->customer = Customer::factory()->create();
    $this->bookings = app(BookingService::class);
    $this->wallet = app(Wallet::class);
});

function creditBooking(string $when): Booking
{
    test()->wallet->grant(test()->customer, 60, null, 'manual');

    return test()->bookings->create(test()->customer, test()->service, local($when), BookingSource::Site, useCredit: true);
}

function paidBooking(string $when): Booking
{
    $booking = test()->bookings->create(test()->customer, test()->service, local($when), BookingSource::Site);
    test()->bookings->markPaid($booking);

    return $booking->fresh();
}

it('devolve 100% do crédito quando o cliente cancela com antecedência', function () {
    $booking = creditBooking('2026-12-03 10:00'); // 48h antes

    $this->bookings->cancel($booking, null, byCustomer: true);

    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($this->wallet->balance($this->customer))->toBe(60);
});

it('retém 40% do crédito quando o cliente cancela em cima da hora', function () {
    $booking = creditBooking('2026-12-01 16:00'); // 6h antes

    $preview = $this->bookings->cancellationPreview($booking, byCustomer: true);
    expect($preview)->toMatchArray(['late' => true, 'retention_percent' => 40, 'retained_minutes' => 24, 'refunded_minutes' => 36]);

    $this->bookings->cancel($booking, null, byCustomer: true);

    expect($this->wallet->balance($this->customer))->toBe(36)
        ->and($this->wallet->outstandingReservation($booking))->toBe([]);
});

it('devolve tudo quando a profissional cancela, mesmo em cima da hora', function () {
    $booking = creditBooking('2026-12-01 16:00');

    $this->bookings->cancel($booking, 1, byCustomer: false);

    expect($this->wallet->balance($this->customer))->toBe(60);
});

it('devolve tudo quando a profissional recusa', function () {
    $booking = creditBooking('2026-12-01 16:00');

    $this->bookings->reject($booking, 1, 'Agenda cheia');

    expect($this->wallet->balance($this->customer))->toBe(60)
        ->and($booking->fresh()->cancel_reason)->toBe('Agenda cheia');
});

it('devolve tudo quando o cliente cancela depois de uma proposta de horário', function () {
    $booking = creditBooking('2026-12-01 16:00');
    $this->bookings->propose($booking, local('2026-12-01 17:00'));

    $this->bookings->cancel($booking->fresh(), null, byCustomer: true);

    expect($this->wallet->balance($this->customer))->toBe(60);
});

it('converte o valor pago em crédito no cancelamento, nunca em dinheiro', function () {
    $booking = paidBooking('2026-12-03 10:00');

    $this->bookings->cancel($booking, null, byCustomer: true);

    $lot = WalletLot::query()->sole();

    expect($this->wallet->balance($this->customer))->toBe(60)
        ->and($lot->source_type)->toBe('booking_refund')
        ->and($lot->entries()->sole()->type)->toBe(WalletEntryType::Refund)
        ->and($lot->expires_at->toDateString())->toBe(now()->addDays(180)->toDateString());
});

it('retém 40% do valor pago no cancelamento tardio', function () {
    $booking = paidBooking('2026-12-01 16:00');

    $this->bookings->cancel($booking, null, byCustomer: true);

    expect($this->wallet->balance($this->customer))->toBe(36);
});

it('retém o percentual na falta e devolve o resto', function () {
    $booking = creditBooking('2026-12-01 13:00');
    $this->bookings->approve($booking);

    $this->travelTo(local('2026-12-01 14:30'));
    $this->bookings->noShow($booking);

    expect($booking->fresh()->status)->toBe(BookingStatus::NoShow)
        ->and($this->wallet->balance($this->customer))->toBe(36);
});

it('não devolve nada de agendamento sem pagamento nem crédito', function () {
    $booking = $this->bookings->create($this->customer, $this->service, local('2026-12-03 10:00'), BookingSource::Site);

    $this->bookings->cancel($booking, null, byCustomer: true);

    expect($this->wallet->balance($this->customer))->toBe(0)
        ->and(WalletLot::query()->count())->toBe(0);
});

it('registra a retenção no histórico', function () {
    $booking = creditBooking('2026-12-01 16:00');

    $this->bookings->cancel($booking, null, byCustomer: true, reason: 'Imprevisto');

    expect($booking->history->last()->note)
        ->toBe('Cancelado pelo cliente. Imprevisto. Retenção de 40%: 24 min retidos, 36 min devolvidos em crédito');
});

it('não cancela duas vezes nem devolve em dobro', function () {
    $booking = creditBooking('2026-12-03 10:00');
    $this->bookings->cancel($booking, null, byCustomer: true);

    try {
        $this->bookings->cancel($booking->fresh(), null, byCustomer: true);
    } catch (SchedulingException) {
    }

    expect($this->wallet->balance($this->customer))->toBe(60);
});
