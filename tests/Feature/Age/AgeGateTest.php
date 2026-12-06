<?php

use App\Domains\Monetization\CustomerAuth;
use App\Http\Middleware\AgeVerified;
use App\Models\Customer;
use App\Models\Service;
use Illuminate\Support\Facades\Crypt;

/*
| Verificação de maior idade (ECA Digital): selfie analisada no celular,
| resultado num cookie de 24 h. Aqui os testes começam sem o cookie.
*/

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->tenant = agendaTenant(slug: 'ana');
    Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
    $this->defaultCookies = [];
    $this->unencryptedCookies = [];
});

it('abre a página com as imagens borradas e o popup da selfie', function () {
    $this->get(tenantUrl($this->tenant, '/'))->assertOk()
        ->assertSee('id="age-gate"', false)
        ->assertSee('Conteúdo para maiores de 18 anos')
        ->assertSee('Verificar com selfie')
        ->assertSee($this->tenant->name)
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->get(tenantUrl($this->tenant, 'agendar'))->assertSee('Verificar com selfie');
    $this->get(hostUrl('directory'))->assertSee('Verificar com selfie');
});

it('libera por 24 horas depois da selfie aprovada', function () {
    $this->post(tenantUrl($this->tenant, 'verificar-idade'), ['result' => 'ok', 'age' => 30, 'back' => '/agendar'])
        ->assertRedirect('/agendar')
        ->assertCookie(AgeVerified::COOKIE);

    $this->withCookie(AgeVerified::COOKIE, (string) now()->addHours(24)->getTimestamp());
    $this->get(tenantUrl($this->tenant, 'agendar'))->assertDontSee('Verificar com selfie');

    $this->travel(25)->hours();
    $this->get(tenantUrl($this->tenant, 'agendar'))->assertSee('Verificar com selfie');
});

it('abaixo de 21 anos pede de novo e na segunda bloqueia até o dia seguinte', function () {
    $this->post(tenantUrl($this->tenant, 'verificar-idade'), ['result' => 'ok', 'age' => 19, 'back' => '/'])
        ->assertRedirect('/')
        ->assertCookieMissing(AgeVerified::COOKIE)
        ->assertSessionHas('age_retry', true);

    $this->post(tenantUrl($this->tenant, 'verificar-idade'), ['result' => 'fail', 'back' => '/'])
        ->assertCookie(AgeVerified::BLOCK_COOKIE)
        ->assertCookieMissing(AgeVerified::COOKIE);

    $this->withCookie(AgeVerified::BLOCK_COOKIE, (string) now()->addHours(24)->getTimestamp());
    $this->get(tenantUrl($this->tenant, '/'))->assertSee('Tente de novo amanhã')->assertDontSee('Verificar com selfie');

    // Bloqueado: nem um "aprovado" depois libera.
    $this->post(tenantUrl($this->tenant, 'verificar-idade'), ['result' => 'ok', 'age' => 40, 'back' => '/'])
        ->assertCookieMissing(AgeVerified::COOKIE);
});

it('não pede para robô de busca, prévia do WhatsApp, pagamento e links diretos', function () {
    $this->get(tenantUrl($this->tenant, '/'), ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertDontSee('Verificar com selfie');
    $this->get(tenantUrl($this->tenant, '/'), ['User-Agent' => 'WhatsApp/2.23.20.0'])->assertDontSee('Verificar com selfie');
    $this->get(tenantUrl($this->tenant, 'conta/entrar'))->assertSee('Verificar com selfie');
    $this->get(tenantUrl($this->tenant, 'checkout/'.str_repeat('x', 48)))->assertNotFound();
});

it('cliente logado não precisa verificar de novo', function () {
    $customer = Customer::factory()->create(['name' => 'Pedro Lima']);
    $this->post(app(CustomerAuth::class)->loginUrl($customer))->assertRedirect('/conta');

    $this->get(tenantUrl($this->tenant, 'agendar'))->assertDontSee('Verificar com selfie');
});

it('quem verificou nos anúncios entra no site dela sem nova selfie', function () {
    $token = AgeVerified::hopToken();

    $this->get(tenantUrl($this->tenant, 'agendar?utm_source=lux&av='.rawurlencode($token)))
        ->assertRedirect(tenantUrl($this->tenant, 'agendar').'?utm_source=lux')
        ->assertCookie(AgeVerified::COOKIE);

    // Token velho ou falso não vale.
    $this->travel(11)->minutes();
    $this->get(tenantUrl($this->tenant, 'agendar?av='.rawurlencode($token)))->assertSee('Verificar com selfie');
    $this->get(tenantUrl($this->tenant, 'agendar?av=forjado'))->assertSee('Verificar com selfie');
    $this->get(tenantUrl($this->tenant, 'agendar?av='.rawurlencode(Crypt::encryptString('outra-coisa'))))->assertSee('Verificar com selfie');
});
