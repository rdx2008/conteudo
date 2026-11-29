<?php

use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\TimeBlock;
use App\Models\User;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->owner = User::factory()->create();
    $this->tenant = agendaTenant(slug: 'ana');
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->service = Service::factory()->create(['duration_minutes' => 60, 'price_cents' => 15000]);
    $this->customer = Customer::factory()->create(['name' => 'Carla']);
    $this->actingAs($this->owner);
});

function painel(string $path): string
{
    return tenantUrl(test()->tenant, 'painel/'.ltrim($path, '/'));
}

it('mostra a semana com os agendamentos no fuso da profissional', function () {
    app(BookingService::class)->create($this->customer, $this->service, local('2026-12-02 10:00'), BookingSource::Site);

    $this->get(painel('agenda'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/Agenda/Index')
            ->has('days', 7)
            ->where('days.2.date', '2026-12-02')
            ->where('days.2.bookings.0.start', '10:00')
            ->where('days.2.bookings.0.customer.name', 'Carla')
            ->has('awaiting', 1));
});

it('lista os horários livres em JSON', function () {
    $this->getJson(painel('agenda/horarios-livres?service_id='.$this->service->id.'&date=2026-12-02'))
        ->assertOk()
        ->assertJsonPath('slots.0', '09:00');
});

it('cria agendamento no painel com cliente novo', function () {
    $this->post(painel('agenda'), [
        'new_customer' => ['name' => 'Nova Cliente', 'phone' => '11988887777', 'email' => 'nova@exemplo.com'],
        'service_id' => $this->service->id,
        'date' => '2026-12-02',
        'time' => '14:00',
    ])->assertSessionHasNoErrors();

    $booking = Booking::query()->sole();

    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->customer->name)->toBe('Nova Cliente')
        ->and($booking->starts_at->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-12-02 14:00');
});

it('mostra a regra violada como aviso, sem erro 500', function () {
    $this->post(painel('agenda'), [
        'customer_id' => $this->customer->id,
        'service_id' => $this->service->id,
        'date' => '2026-12-02',
        'time' => '19:00',
    ])->assertRedirect()->assertSessionHasErrors('booking');
});

it('recusa ação desconhecida', function () {
    $booking = app(BookingService::class)->create($this->customer, $this->service, local('2026-12-02 10:00'), BookingSource::Site);

    $this->post(painel("agenda/{$booking->id}/apagar-tudo"))->assertNotFound();
});

it('não abre agendamento de outra profissional', function () {
    $other = agendaTenant(slug: 'bia');
    $foreign = app(CurrentTenant::class)->run($other, function () {
        $service = Service::factory()->create();
        $customer = Customer::factory()->create();

        return app(BookingService::class)->create($customer, $service, local('2026-12-02 10:00'), BookingSource::Site);
    });

    $this->get(painel("agenda/{$foreign->id}"))->assertNotFound();
    $this->post(painel("agenda/{$foreign->id}/approve"))->assertNotFound();
});

it('ajusta crédito com motivo obrigatório', function () {
    $this->post(painel("clientes/{$this->customer->id}/creditos"), ['minutes' => 120])
        ->assertSessionHasErrors('reason');

    $this->post(painel("clientes/{$this->customer->id}/creditos"), ['minutes' => 120, 'reason' => 'Cortesia'])
        ->assertSessionHasNoErrors();

    $this->post(painel("clientes/{$this->customer->id}/creditos"), ['minutes' => -30, 'reason' => 'Correção'])
        ->assertSessionHasNoErrors();

    expect(app(Wallet::class)->balance($this->customer))->toBe(90);

    $this->get(painel("clientes/{$this->customer->id}"))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/Customers/Show')
            ->where('balanceMinutes', 90)
            ->has('entries', 2));
});

it('bloqueia e desbloqueia cliente', function () {
    $this->post(painel("clientes/{$this->customer->id}/bloqueio"), ['reason' => 'Faltas seguidas'])->assertSessionHasNoErrors();
    expect($this->customer->fresh()->is_blocked)->toBeTrue();

    $this->post(painel("clientes/{$this->customer->id}/bloqueio"))->assertSessionHasNoErrors();
    expect($this->customer->fresh()->is_blocked)->toBeFalse();
});

it('busca clientes por nome e telefone', function () {
    Customer::factory()->create(['name' => 'Juliana', 'phone' => '11977776666']);

    $this->get(painel('clientes?busca=jul'))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('customers.data.0.name', 'Juliana'));

    $this->get(painel('clientes?busca=7777'))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));
});

it('cria serviço com preço em reais', function () {
    $this->post(painel('servicos'), ['name' => 'Shiatsu Teste', 'price' => '189.90', 'duration_minutes' => 90, 'is_active' => true])
        ->assertSessionHasNoErrors();

    expect(Service::query()->where('name', 'Shiatsu Teste')->sole()->price_cents)->toBe(18990);
});

it('não exclui serviço com agendamentos', function () {
    app(BookingService::class)->create($this->customer, $this->service, local('2026-12-02 10:00'), BookingSource::Site);

    $this->delete(painel("servicos/{$this->service->id}"))->assertSessionHas('error');

    expect(Service::query()->find($this->service->id))->not->toBeNull();
});

it('salva a grade semanal e recusa faixas sobrepostas', function () {
    $this->put(painel('horarios/semana'), ['week' => [
        ['weekday' => 1, 'intervals' => [['start' => '09:00', 'end' => '12:00'], ['start' => '11:00', 'end' => '15:00']]],
    ]])->assertSessionHasErrors('week.0.intervals.1.start');

    $this->put(painel('horarios/semana'), ['week' => [
        ['weekday' => 1, 'intervals' => [['start' => '10:00', 'end' => '16:00']]],
        ['weekday' => 2, 'intervals' => []],
    ]])->assertSessionHasNoErrors();

    expect(WorkingHour::query()->count())->toBe(1);
});

it('cria bloqueio parcial e de dia inteiro', function () {
    $this->post(painel('horarios/bloqueios'), ['date' => '2026-12-05', 'full_day' => true])->assertSessionHasNoErrors();
    $this->post(painel('horarios/bloqueios'), ['date' => '2026-12-06', 'full_day' => false, 'start' => '14:00', 'end' => '16:00'])->assertSessionHasNoErrors();
    $this->post(painel('horarios/bloqueios'), ['date' => '2026-12-07', 'full_day' => false])->assertSessionHasErrors(['start', 'end']);

    expect(TimeBlock::query()->count())->toBe(2);
});

it('salva as regras e valida os limites', function () {
    $settings = [...SchedulingSettings::DEFAULTS, 'retention_percent' => 150];

    $this->put(painel('horarios/configuracoes'), $settings)->assertSessionHasErrors('retention_percent');

    $this->put(painel('horarios/configuracoes'), [...$settings, 'retention_percent' => 50])->assertSessionHasNoErrors();

    expect($this->tenant->fresh()->settings['scheduling']['retention_percent'])->toBe(50);
});

it('mostra a visão geral com os números da agenda', function () {
    app(BookingService::class)->create($this->customer, $this->service, local('2026-12-01 15:00'), BookingSource::Site);

    $this->get(painel('/'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/Dashboard')
            ->where('stats.today', 1)
            ->where('stats.awaiting', 1));
});
