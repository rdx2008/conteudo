<?php

use App\Domains\Monetization\CustomerAuth;
use App\Models\Customer;
use App\Models\Service;

/*
| Acesso do cliente sem burocracia: cliente novo já sai do agendamento com
| a conta aberta; link de entrada de um toque e uso único; link de sair
| das mensagens que não abre a conta.
*/

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->tenant = agendaTenant(slug: 'ana');
    $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
});

function bookAs(string $email): void
{
    test()->post(tenantUrl(test()->tenant, 'agendar'), [
        'service_id' => test()->service->id, 'date' => '2026-12-03', 'time' => '10:00',
        'name' => 'Pedro Lima', 'email' => $email, 'phone' => '11999990000',
    ]);
}

it('cliente novo sai do agendamento com a conta aberta neste aparelho', function () {
    bookAs('pedro@exemplo.com');

    $this->get(tenantUrl($this->tenant, 'conta'))->assertOk()->assertSee('Pedro');
});

it('e-mail que já existia não abre a conta de ninguém', function () {
    Customer::factory()->create(['name' => 'Dono Verdadeiro', 'email' => 'dono@exemplo.com']);

    bookAs('dono@exemplo.com');

    $this->get(tenantUrl($this->tenant, 'conta'))->assertRedirect(tenantUrl($this->tenant, 'conta/entrar'));
});

it('o link de sair das mensagens desliga o WhatsApp sem entrar na conta', function () {
    $customer = Customer::factory()->create(['name' => 'Bia Souza']);
    $url = app(CustomerAuth::class)->optOutUrl($customer);

    $this->get($url)->assertOk()->assertSee('Parar de receber avisos?');
    expect($customer->refresh()->whatsapp_opt_out_at)->toBeNull();

    $this->post($url)->assertOk()->assertSee('Pronto, sem mais avisos');
    expect($customer->refresh()->whatsapp_opt_out_at)->not->toBeNull();

    $this->get(tenantUrl($this->tenant, 'conta'))->assertRedirect(tenantUrl($this->tenant, 'conta/entrar'));
    // Trocar o cliente no endereço quebra a assinatura.
    $other = Customer::factory()->create();
    $this->get(str_replace('/mensagens/'.$customer->id, '/mensagens/'.$other->id, $url))->assertForbidden();
});
