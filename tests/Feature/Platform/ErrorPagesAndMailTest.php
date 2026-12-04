<?php

use App\Mail\NoticeMail;
use App\Models\Plan;
use App\Support\Tenancy\CurrentTenant;
use Database\Factories\TenantFactory;

/*
| Páginas de erro e e-mails no visual LUX, em português.
*/

it('mostra o 404 da plataforma em português', function () {
    $this->get('http://'.config('platform.hosts.platform').'/nao-existe')
        ->assertNotFound()
        ->assertSee('Página não encontrada')
        ->assertSee('Ir para o início')
        ->assertDontSee('Not Found');
});

it('mostra o 404 dos anúncios com o caminho de volta para os anúncios', function () {
    $this->get('http://'.config('platform.hosts.directory').'/nao-existe')
        ->assertNotFound()
        ->assertSee('Página não encontrada · Anúncios', false)
        ->assertSee('Ver os anúncios');
});

it('mostra o 404 do site da profissional com o nome dela', function () {
    $tenant = TenantFactory::provisioned(plan: Plan::factory()->create(), slug: 'ana');
    app(CurrentTenant::class)->set(null);

    $this->get(tenantUrl($tenant, '/nao-existe'))
        ->assertNotFound()
        ->assertSee($tenant->name)
        ->assertSee('Voltar ao site');
});

it('monta o e-mail da profissional com o nome dela no topo', function () {
    $html = (new NoticeMail('Horário confirmado', 'Oi, *Carla*!', 'https://exemplo.test/r/1', 'Ana Terapias'))->render();

    expect($html)->toContain('Ana Terapias')
        ->toContain('Enviado por Ana Terapias')
        ->toContain('#c9a227')
        ->not->toContain('plataforma/logo.png');
});

it('monta o aviso da plataforma com o logo', function () {
    $html = (new NoticeMail('Mensalidade', 'Oi!'))->render();

    expect($html)->toContain('plataforma/logo.png')
        ->not->toContain('Enviado por');
});
