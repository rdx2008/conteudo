<?php

use App\Enums\DomainType;
use App\Enums\TenantStatus;
use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use Database\Factories\TenantFactory;

it('mostra o site da plataforma no host principal', function () {
    $this->get(hostUrl('platform'))
        ->assertOk()
        ->assertSee('Agenda, pagamentos e presença online');
});

it('mostra o diretório no host do diretório', function () {
    $this->get(hostUrl('directory'))
        ->assertOk()
        ->assertSee('Diretório de profissionais');
});

it('redireciona o encurtador para a plataforma', function () {
    $this->get(hostUrl('shortener', 'abc123'))
        ->assertRedirect('https://'.config('platform.hosts.platform'));
});

it('mostra o site da profissional no subdomínio dela', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana');
    app(CurrentTenant::class)->run($tenant, fn () => Service::factory()->create(['name' => 'Pedras Quentes']));

    $this->get(tenantUrl($tenant))
        ->assertOk()
        ->assertSee($tenant->name)
        ->assertSee('Pedras Quentes');
});

it('não mostra serviços de outra profissional', function () {
    $ana = TenantFactory::provisioned(slug: 'ana');
    $bia = TenantFactory::provisioned(slug: 'bia');
    app(CurrentTenant::class)->run($bia, fn () => Service::factory()->create(['name' => 'Exclusivo da Bia']));

    $this->get(tenantUrl($ana))
        ->assertOk()
        ->assertDontSee('Exclusivo da Bia');
});

it('responde 404 para host que não é de ninguém', function () {
    $this->get('http://desconhecido.plataforma.test/')->assertNotFound();
    $this->get('http://dominio-qualquer.com.br/')->assertNotFound();
});

it('só atende domínio próprio depois de verificado', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana');
    $domain = $tenant->domains()->create([
        'host' => 'anaterapias.com.br',
        'type' => DomainType::Custom,
    ]);

    $this->get('http://anaterapias.com.br/')->assertNotFound();

    $domain->update(['verified_at' => now()]);

    $this->get('http://anaterapias.com.br/')->assertOk()->assertSee($tenant->name);
});

it('tira o site do ar quando a profissional está suspensa', function (TenantStatus $status) {
    $tenant = TenantFactory::provisioned(slug: 'ana', status: $status);

    $this->get(tenantUrl($tenant))
        ->assertStatus(503)
        ->assertSee('temporariamente indisponível');
})->with([TenantStatus::Pending, TenantStatus::Suspended, TenantStatus::Canceled]);

it('mantém o site no ar durante a carência', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana', status: TenantStatus::Overdue);

    $this->get(tenantUrl($tenant))->assertOk();
});

it('não deixa rotas de profissional capturarem o host do admin', function () {
    $this->get(hostUrl('admin', 'entrar'))->assertNotFound();
});

it('abre o login do painel admin só no host do admin', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana');

    $this->get(hostUrl('admin', 'login'))->assertOk();
    $this->get(tenantUrl($tenant, 'login'))->assertNotFound();
});
