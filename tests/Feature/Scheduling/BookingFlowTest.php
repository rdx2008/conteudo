<?php

use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingException;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->tenant = agendaTenant();
    $this->service = Service::factory()->create(['duration_minutes' => 60, 'price_cents' => 15000]);
    $this->customer = Customer::factory()->create();
    $this->bookings = app(BookingService::class);
    $this->wallet = app(Wallet::class);
});

function siteBooking(string $when = '2026-12-02 10:00', bool $useCredit = false): Booking
{
    return test()->bookings->create(test()->customer, test()->service, local($when), BookingSource::Site, useCredit: $useCredit);
}

describe('criação', function () {
    it('cria pelo site aguardando aprovação, com histórico', function () {
        $booking = siteBooking();

        expect($booking->status)->toBe(BookingStatus::Pending)
            ->and($booking->starts_at->format('Y-m-d H:i'))->toBe('2026-12-02 13:00') // UTC
            ->and($booking->ends_at->diffInMinutes($booking->starts_at, true))->toEqual(60)
            ->and($booking->price_cents)->toBe(15000)
            ->and($booking->manage_token)->toHaveLength(48)
            ->and($booking->history()->pluck('to')->all())->toBe(['pending']);
    });

    it('confirma direto quando a profissional cria pelo painel', function () {
        $booking = $this->bookings->create($this->customer, $this->service, local('2026-12-02 10:00'), BookingSource::Panel);

        expect($booking->status)->toBe(BookingStatus::Confirmed);
    });

    it('confirma direto com aprovação automática ligada', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'auto_confirm' => true]);

        expect(siteBooking()->status)->toBe(BookingStatus::Confirmed);
    });

    it('exige pagamento com pré-pagamento ligado e define o prazo', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'prepay_required' => true]);

        $booking = siteBooking();

        expect($booking->status)->toBe(BookingStatus::PendingPayment)
            ->and($booking->payment_due_at->equalTo(now()->addMinutes(30)))->toBeTrue();
    });

    it('dispensa o pré-pagamento quando o crédito cobre', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'prepay_required' => true]);
        $this->wallet->grant($this->customer, 120, null, 'manual');

        $booking = siteBooking(useCredit: true);

        expect($booking->status)->toBe(BookingStatus::Pending)
            ->and($booking->credit_minutes_used)->toBe(60)
            ->and($this->wallet->balance($this->customer))->toBe(60);
    });

    it('recusa horário já ocupado', function () {
        siteBooking();
        $other = Customer::factory()->create();

        $this->bookings->create($other, $this->service, local('2026-12-02 10:30'), BookingSource::Site);
    })->throws(SchedulingException::class, 'Esse horário não está mais disponível');

    it('recusa horário fora da grade pelo site', function () {
        siteBooking('2026-12-02 19:00');
    })->throws(SchedulingException::class);

    it('aceita horário fora da grade no painel, mas nunca sobreposto', function () {
        $late = $this->bookings->create($this->customer, $this->service, local('2026-12-02 19:00'), BookingSource::Panel, allowOutsideHours: true);
        expect($late->status)->toBe(BookingStatus::Confirmed);

        $this->bookings->create($this->customer, $this->service, local('2026-12-02 19:30'), BookingSource::Panel, allowOutsideHours: true);
    })->throws(SchedulingException::class, 'Já existe um agendamento nesse horário.');

    it('recusa cliente bloqueado', function () {
        $this->customer->update(['is_blocked' => true, 'block_reason' => 'Faltas']);

        siteBooking();
    })->throws(SchedulingException::class, 'Não foi possível concluir o agendamento');

    it('recusa crédito insuficiente e não deixa agendamento órfão', function () {
        $this->wallet->grant($this->customer, 30, null, 'manual');

        try {
            siteBooking(useCredit: true);
        } catch (SchedulingException $e) {
            expect($e->getMessage())->toBe('Saldo de créditos insuficiente.');
        }

        expect(Booking::query()->count())->toBe(0)
            ->and($this->wallet->balance($this->customer))->toBe(30);
    });
});

describe('transições', function () {
    it('aprova um pendente', function () {
        $booking = siteBooking();
        $this->bookings->approve($booking, User::factory()->create()->id);

        expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
            ->and($booking->history()->count())->toBe(2);
    });

    it('não aprova duas vezes', function () {
        $booking = siteBooking();
        $this->bookings->approve($booking);
        $this->bookings->approve($booking);
    })->throws(SchedulingException::class, 'Não é possível passar de "Confirmado" para "Confirmado".');

    it('não conclui antes do horário', function () {
        $booking = siteBooking();
        $this->bookings->approve($booking);
        $this->bookings->complete($booking);
    })->throws(SchedulingException::class, 'O atendimento ainda não começou.');

    it('conclui e consome o crédito reservado', function () {
        $this->wallet->grant($this->customer, 60, null, 'manual');
        $booking = siteBooking(useCredit: true);
        $this->bookings->approve($booking);

        $this->travelTo(local('2026-12-02 11:00'));
        $this->bookings->complete($booking);

        expect($booking->fresh()->status)->toBe(BookingStatus::Completed)
            ->and($this->wallet->balance($this->customer))->toBe(0)
            ->and($this->wallet->outstandingReservation($booking))->toBe([]);
    });

    it('marca como pago e sai de aguardando pagamento', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'prepay_required' => true]);
        $booking = siteBooking();

        $this->bookings->markPaid($booking);

        expect($booking->fresh())
            ->status->toBe(BookingStatus::Pending)
            ->paid_cents->toBe(15000)
            ->payment_due_at->toBeNull();
    });

    it('expira o pagamento vencido e libera o horário', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'prepay_required' => true]);
        $booking = siteBooking();

        $this->travel(29)->minutes();
        expect($this->bookings->expireUnpaid())->toBe(0);

        $this->travel(2)->minutes();
        expect($this->bookings->expireUnpaid())->toBe(1)
            ->and($booking->fresh()->status)->toBe(BookingStatus::Expired);
    });

    it('libera pendentes sem aprovação depois do prazo configurado', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'pending_auto_release_hours' => 6]);
        $booking = siteBooking();

        $this->travel(7)->hours();

        expect($this->bookings->releaseStalePending())->toBe(1)
            ->and($booking->fresh()->status)->toBe(BookingStatus::Cancelled);
    });
});

describe('proposta e remarcação', function () {
    it('propõe novo horário e o cliente aceita', function () {
        $booking = siteBooking();
        $this->bookings->propose($booking, local('2026-12-03 15:00'));

        expect($booking->fresh()->status)->toBe(BookingStatus::ReschedulingPending);

        $this->bookings->acceptProposal($booking->fresh());

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::Confirmed)
            ->and($fresh->starts_at->setTimezone('America/Sao_Paulo')->format('d/m H:i'))->toBe('03/12 15:00')
            ->and($fresh->proposed_starts_at)->toBeNull()
            ->and($fresh->confirmed_by_client_at)->not->toBeNull();
    });

    it('cliente remarca dentro do limite e respeitando a antecedência', function () {
        $booking = siteBooking();

        $this->bookings->reschedule($booking, local('2026-12-04 10:00'), null, byCustomer: true);

        expect($booking->fresh()->reschedule_count)->toBe(1);

        $this->bookings->reschedule($booking->fresh(), local('2026-12-05 10:00'), null, byCustomer: true);
    })->throws(SchedulingException::class, 'limite de remarcações');

    it('cliente não remarca com menos de 24h', function () {
        $booking = siteBooking('2026-12-01 16:00');

        $this->bookings->reschedule($booking, local('2026-12-04 10:00'), null, byCustomer: true);
    })->throws(SchedulingException::class, '24 horas');

    it('profissional remarca sem limite', function () {
        $booking = siteBooking();

        $this->bookings->reschedule($booking, local('2026-12-04 10:00'), 1, byCustomer: false);
        $this->bookings->reschedule($booking->fresh(), local('2026-12-05 10:00'), 1, byCustomer: false);

        expect($booking->fresh()->reschedule_count)->toBe(0);
    });
});
