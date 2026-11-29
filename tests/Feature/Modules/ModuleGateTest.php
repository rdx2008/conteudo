<?php

use App\Enums\Module;
use App\Enums\TenantStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Plan;
use Database\Factories\TenantFactory;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->essencial = Plan::factory()->withModules([Module::Scheduling, Module::Bio])->create();
});

it('libera o módulo contratado', function () {
    $tenant = TenantFactory::provisioned(plan: $this->essencial, slug: 'ana');

    $this->actingAs($tenant->owner)
        ->get(tenantUrl($tenant, 'painel/links'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/ModulePlaceholder')
            ->where('module.slug', 'bio'));
});

it('libera a agenda, módulo base, em todos os planos', function () {
    $tenant = TenantFactory::provisioned(plan: $this->essencial, slug: 'ana');

    foreach (['agenda', 'clientes', 'servicos', 'horarios'] as $path) {
        $this->actingAs($tenant->owner)
            ->get(tenantUrl($tenant, 'painel/'.$path))
            ->assertOk();
    }
});

it('bloqueia a agenda com a assinatura suspensa', function () {
    $tenant = TenantFactory::provisioned(plan: $this->essencial, slug: 'ana', status: TenantStatus::Suspended);

    $this->actingAs($tenant->owner)
        ->get(tenantUrl($tenant, 'painel/clientes'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/ModuleLocked')
            ->where('reason', 'tenant_inactive'));
});

it('bloqueia o módulo não contratado com a tela de contratação', function () {
    $tenant = TenantFactory::provisioned(plan: $this->essencial, slug: 'ana');

    $this->actingAs($tenant->owner)
        ->get(tenantUrl($tenant, 'painel/packs'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/ModuleLocked')
            ->where('module.slug', 'vault')
            ->where('reason', 'not_contracted'));
});

it('responde 200 na navegação Inertia para renderizar a tela de bloqueio', function () {
    $tenant = TenantFactory::provisioned(plan: $this->essencial, slug: 'ana');

    // O cliente Inertia sempre manda a versão dos assets. Sem ela, com o
    // build do Vite presente, o servidor responde 409 pedindo recarga.
    $version = (string) app(HandleInertiaRequests::class)->version(request());

    $this->actingAs($tenant->owner)
        ->get(tenantUrl($tenant, 'painel/packs'), ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
        ->assertOk()
        ->assertJsonPath('component', 'Painel/ModuleLocked');
});

it('devolve module_inactive para chamadas de API', function () {
    $tenant = TenantFactory::provisioned(plan: $this->essencial, slug: 'ana');

    $this->actingAs($tenant->owner)
        ->getJson(tenantUrl($tenant, 'painel/video'))
        ->assertForbidden()
        ->assertJson(['code' => 'module_inactive']);
});

it('mantém os módulos durante a carência e tira na suspensão', function () {
    $complete = Plan::factory()->complete()->create();
    $tenant = TenantFactory::provisioned(plan: $complete, slug: 'ana', status: TenantStatus::Overdue);

    expect($tenant->hasModule(Module::Vault))->toBeTrue();

    $tenant->update(['status' => TenantStatus::Suspended]);

    expect($tenant->fresh()->activeModules())->toBe([])
        ->and($tenant->fresh()->contractedModules())->toHaveCount(7);
});

it('propaga para os tenants a mudança de módulos do plano', function () {
    $tenant = TenantFactory::provisioned(plan: $this->essencial, slug: 'ana');

    expect($tenant->hasModule(Module::Vip))->toBeFalse();

    $this->essencial->update(['module_list' => ['scheduling', 'bio', 'vip']]);

    expect($tenant->fresh()->hasModule(Module::Vip))->toBeTrue();
});

it('grava os módulos base mesmo se o plano não listar', function () {
    $plan = Plan::factory()->withModules([Module::Vault])->create();

    expect($plan->fresh()->module_list)->toBe(['scheduling', 'bio', 'vault']);
});
