<?php

use App\Domains\Scheduling\Wallet;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/*
| Critério de pronto da Fase 1, de ponta a ponta pelas rotas:
| cliente agenda pelo site, profissional aprova, cancelamento devolve
| crédito certo.
*/
beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->owner = User::factory()->create();
    $this->tenant = agendaTenant(slug: 'ana');
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
});

function bookViaSite(array $overrides = []): TestResponse
{
    return test()->post(tenantUrl(test()->tenant, 'agendar'), [
        'service_id' => test()->service->id,
        'date' => '2026-12-03',
        'time' => '10:00',
        'name' => 'Carla Mendes',
        'email' => 'Carla@Exemplo.com ',
        'phone' => '11999990000',
        ...$overrides,
    ]);
}

it('mostra serviços, dias e horários livres no site', function () {
    $this->get(tenantUrl($this->tenant, 'agendar'))
        ->assertOk()
        ->assertSee('Relaxante');

    $this->get(tenantUrl($this->tenant, 'agendar?servico='.$this->service->id.'&data=2026-12-03'))
        ->assertOk()
        ->assertSee('09:00')
        ->assertSee('17:00')
        ->assertDontSee('12:30');
});

it('cliente agenda, profissional aprova e o cliente cancela com devolução certa', function () {
    // 1. Cliente agenda pelo site.
    $response = bookViaSite();
    $booking = Booking::query()->sole();
    $response->assertRedirect(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token));

    expect($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->customer->email)->toBe('carla@exemplo.com');

    // 2. Profissional aprova pelo painel.
    $this->actingAs($this->owner)
        ->post(tenantUrl($this->tenant, "painel/agenda/{$booking->id}/approve"))
        ->assertSessionHasNoErrors();

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);

    // 3. Pagamento registrado (a cobrança online entra na Fase 2).
    $this->post(tenantUrl($this->tenant, "painel/agenda/{$booking->id}/mark-paid"));
    auth()->logout();

    // 4. Cliente cancela pelo link com menos de 24h: retém 40%, devolve 36 min.
    $this->travelTo(local('2026-12-03 08:00'));

    $this->get(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token))
        ->assertOk()
        ->assertSee('40%');

    $this->post(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token.'/cancelar'), ['reason' => 'Imprevisto'])
        ->assertSessionHasNoErrors();

    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and(app(Wallet::class)->balance($booking->customer))->toBe(36);
});

it('reaproveita a ficha do cliente pelo e-mail', function () {
    bookViaSite();
    bookViaSite(['time' => '14:00', 'name' => 'Outro Nome', 'email' => 'carla@exemplo.com']);

    expect(Customer::query()->count())->toBe(1)
        ->and(Booking::query()->count())->toBe(2);
});

it('recusa horário ocupado com mensagem clara', function () {
    bookViaSite();

    bookViaSite(['email' => 'outra@exemplo.com', 'time' => '10:30'])
        ->assertSessionHasErrors(['booking' => 'Esse horário não está mais disponível. Escolha outro.']);
});

it('ignora envio de robô pelo campo invisível', function () {
    bookViaSite(['website' => 'http://spam.example'])->assertStatus(422);

    expect(Booking::query()->count())->toBe(0);
});

it('cliente aceita a proposta de novo horário pelo link', function () {
    bookViaSite();
    $booking = Booking::query()->sole();

    $this->actingAs($this->owner)
        ->post(tenantUrl($this->tenant, "painel/agenda/{$booking->id}/propose"), ['date' => '2026-12-04', 'time' => '15:00'])
        ->assertSessionHasNoErrors();
    auth()->logout();

    $this->get(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token))->assertSee('Novo horário proposto');
    $this->post(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token.'/aceitar'))->assertSessionHasNoErrors();

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->fresh()->starts_at->setTimezone('America/Sao_Paulo')->format('d/m H:i'))->toBe('04/12 15:00');
});

it('não abre o link de agendamento de outra profissional', function () {
    bookViaSite();
    $token = Booking::query()->sole()->manage_token;

    $other = agendaTenant(slug: 'bia');

    $this->get(tenantUrl($other, 'reserva/'.$token))->assertNotFound();
});
