<?php

use App\Domains\Platform\Actions\CreateTenant;
use App\Enums\DomainType;
use App\Enums\Module;
use App\Enums\TenantRole;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->create = app(CreateTenant::class);
    $this->plan = Plan::factory()->withModules([Module::Packages])->create();
});

it('cria tenant com subdomínio verificado, dono e módulos do plano', function () {
    $owner = User::factory()->create();

    $tenant = ($this->create)('Ana Terapias', $owner, $this->plan);

    expect($tenant->slug)->toBe('ana-terapias')
        ->and($tenant->roleOf($owner))->toBe(TenantRole::Owner)
        ->and($tenant->contractedModules())->toBe([Module::Scheduling, Module::Bio, Module::Packages]);

    $domain = $tenant->domains()->sole();

    expect($domain->host)->toBe('ana-terapias.'.config('platform.domain'))
        ->and($domain->type)->toBe(DomainType::Subdomain)
        ->and($domain->isVerified())->toBeTrue();
});

it('gera slug único quando o nome se repete', function () {
    $first = ($this->create)('Ana', User::factory()->create(), $this->plan);
    $second = ($this->create)('Ana', User::factory()->create(), $this->plan);

    expect($first->slug)->toBe('ana')
        ->and($second->slug)->toBe('ana-2');
});

it('nunca usa slug reservado', function () {
    $tenant = ($this->create)('Admin', User::factory()->create(), $this->plan);

    expect($tenant->slug)->toBe('admin-2');
});

it('recusa nome que não gera slug', function () {
    ($this->create)('!!!', User::factory()->create(), $this->plan);
})->throws(ValidationException::class);
