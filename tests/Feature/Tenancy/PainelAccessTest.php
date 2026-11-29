<?php

use App\Enums\TenantStatus;
use App\Models\User;
use Database\Factories\TenantFactory;
use Inertia\Testing\AssertableInertia as Assert;

it('manda visitante para o login do próprio host', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana');

    $this->get(tenantUrl($tenant, 'painel'))
        ->assertRedirect(tenantUrl($tenant, 'entrar'));
});

it('leva a profissional ao painel depois do login', function () {
    $owner = User::factory()->create(['password' => 'segredo-de-teste']);
    $tenant = TenantFactory::provisioned(slug: 'ana', owner: $owner);

    $this->post(tenantUrl($tenant, 'entrar'), [
        'email' => $owner->email,
        'password' => 'segredo-de-teste',
    ])->assertRedirect(tenantUrl($tenant, 'painel'));

    $this->get(tenantUrl($tenant, 'painel'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/Dashboard')
            ->where('tenant.slug', 'ana')
            ->has('modules', 7));
});

it('recusa senha errada', function () {
    $owner = User::factory()->create(['password' => 'segredo-de-teste']);
    $tenant = TenantFactory::provisioned(slug: 'ana', owner: $owner);

    $this->post(tenantUrl($tenant, 'entrar'), [
        'email' => $owner->email,
        'password' => 'errada',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('bloqueia o painel de outra profissional', function () {
    $ana = TenantFactory::provisioned(slug: 'ana');
    $bia = TenantFactory::provisioned(slug: 'bia');

    $this->actingAs($ana->owner)
        ->get(tenantUrl($bia, 'painel'))
        ->assertForbidden();
});

it('bloqueia o painel para cliente que não é membro', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana');

    $this->actingAs(User::factory()->create())
        ->get(tenantUrl($tenant, 'painel'))
        ->assertForbidden();
});

it('limita tentativas de login', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana');

    foreach (range(1, 5) as $attempt) {
        $this->post(tenantUrl($tenant, 'entrar'), ['email' => 'x@exemplo.com', 'password' => 'errada']);
    }

    $this->post(tenantUrl($tenant, 'entrar'), ['email' => 'x@exemplo.com', 'password' => 'errada'])
        ->assertTooManyRequests();
});

it('deixa a profissional suspensa entrar, mas com todos os módulos bloqueados', function () {
    $tenant = TenantFactory::provisioned(slug: 'ana', status: TenantStatus::Suspended);

    $this->actingAs($tenant->owner)
        ->get(tenantUrl($tenant, 'painel'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenant.allowsModules', false)
            ->where('modules', fn ($modules) => collect($modules)->every(fn ($m) => $m['active'] === false)));
});
