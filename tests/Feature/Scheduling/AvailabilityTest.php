<?php

use App\Domains\Scheduling\Availability;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingSettings;
use App\Enums\BookingSource;
use App\Models\Customer;
use App\Models\Service;
use App\Models\TimeBlock;
use App\Support\Tenancy\CurrentTenant;

// Agora: terça 01/12/2026 10:00 em São Paulo. Dia testado: quarta 02/12.
beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->tenant = agendaTenant();
    $this->service = Service::factory()->create(['duration_minutes' => 60, 'price_cents' => 15000]);
});

/** @return list<string> horários locais H:i */
function slotTimes(Service $service, string $date): array
{
    $tenant = app(CurrentTenant::class)->getOrFail();

    return array_map(
        fn ($slot) => $slot->setTimezone($tenant->timezone)->format('H:i'),
        Availability::for($tenant)->slots($service, $date),
    );
}

it('gera horários dentro das faixas, pulando o almoço', function () {
    expect(slotTimes($this->service, '2026-12-02'))->toBe([
        '09:00', '09:30', '10:00', '10:30', '11:00',
        '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00',
    ]);
});

it('devolve os horários em UTC', function () {
    $first = Availability::for($this->tenant)->slots($this->service, '2026-12-02')[0];

    // São Paulo é UTC-3: 09:00 local = 12:00 UTC.
    expect($first->timezoneName)->toBe('UTC')
        ->and($first->format('H:i'))->toBe('12:00');
});

it('não abre agenda no domingo, sem faixa cadastrada', function () {
    expect(slotTimes($this->service, '2026-12-06'))->toBe([]);
});

it('respeita a antecedência mínima', function () {
    // Hoje 10:00 com antecedência de 2h: primeiro horário 12:00, que é almoço.
    expect(slotTimes($this->service, '2026-12-01')[0])->toBe('13:00');
});

it('não oferece datas passadas nem além do limite de dias', function () {
    expect(slotTimes($this->service, '2026-11-30'))->toBe([])
        ->and(slotTimes($this->service, '2027-03-01'))->toBe([]);
});

it('remove o dia inteiro com bloqueio sem horário', function () {
    TimeBlock::query()->create(['date' => '2026-12-02', 'reason' => 'Feriado']);

    expect(slotTimes($this->service, '2026-12-02'))->toBe([]);
});

it('remove só a faixa de um bloqueio parcial', function () {
    TimeBlock::query()->create(['date' => '2026-12-02', 'start_time' => '14:00', 'end_time' => '16:00']);

    expect(slotTimes($this->service, '2026-12-02'))->toBe([
        '09:00', '09:30', '10:00', '10:30', '11:00',
        '13:00', '16:00', '16:30', '17:00',
    ]);
});

it('não oferece horário que cruza um agendamento', function () {
    $customer = Customer::factory()->create();
    app(BookingService::class)->create($customer, $this->service, local('2026-12-02 10:00'), BookingSource::Site);

    expect(slotTimes($this->service, '2026-12-02'))->toBe([
        '09:00', '11:00',
        '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00',
    ]);
});

it('aplica o buffer entre atendimentos', function () {
    SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'buffer_minutes' => 30]);
    $customer = Customer::factory()->create();
    app(BookingService::class)->create($customer, $this->service, local('2026-12-02 10:00'), BookingSource::Site);

    // 10:00-11:00 ocupado + 30 min de cada lado: 09:30 a 11:30 bloqueado.
    expect(array_slice(slotTimes($this->service, '2026-12-02'), 0, 2))->toBe(['13:00', '13:30']);
});

it('libera o horário de agendamento cancelado', function () {
    $customer = Customer::factory()->create();
    $booking = app(BookingService::class)->create($customer, $this->service, local('2026-12-02 10:00'), BookingSource::Site);
    app(BookingService::class)->cancel($booking, null, byCustomer: false);

    expect(slotTimes($this->service, '2026-12-02'))->toContain('10:00');
});

it('usa o fuso da profissional', function () {
    $this->tenant->update(['timezone' => 'America/Manaus']); // UTC-4

    $first = Availability::for($this->tenant)->slots($this->service, '2026-12-02')[0];

    expect($first->format('H:i'))->toBe('13:00');
});
