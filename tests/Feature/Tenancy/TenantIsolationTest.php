<?php

use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\MissingTenantException;
use Database\Factories\TenantFactory;

beforeEach(function () {
    $this->ana = TenantFactory::provisioned(slug: 'ana');
    $this->bia = TenantFactory::provisioned(slug: 'bia');
    $this->current = app(CurrentTenant::class);

    $this->current->run($this->ana, fn () => Service::factory()->count(3)->create());
    $this->current->run($this->bia, fn () => Service::factory()->count(2)->create());
});

it('preenche tenant_id a partir do tenant atual', function () {
    $service = $this->current->run($this->ana, fn () => Service::factory()->create());

    expect($service->tenant_id)->toBe($this->ana->id);
});

it('só enxerga os dados do tenant atual', function () {
    $anaIds = $this->current->run($this->ana, fn () => Service::query()->pluck('tenant_id')->unique()->all());
    $biaCount = $this->current->run($this->bia, fn () => Service::query()->count());

    expect($anaIds)->toBe([$this->ana->id])
        ->and($biaCount)->toBe(2);
});

it('não acha registro de outro tenant nem pelo id', function () {
    $anaService = $this->current->run($this->ana, fn () => Service::query()->firstOrFail());

    $found = $this->current->run($this->bia, fn () => Service::query()->find($anaService->id));

    expect($found)->toBeNull();
});

it('não retorna nada sem tenant no contexto', function () {
    expect(Service::query()->count())->toBe(0);
});

it('recusa criar registro sem tenant no contexto', function () {
    Service::factory()->create();
})->throws(MissingTenantException::class);

it('impede mover um registro para outro tenant', function () {
    $this->current->run($this->ana, function () {
        $service = Service::query()->firstOrFail();
        $service->tenant_id = $this->bia->id;
        $service->save();
    });
})->throws(LogicException::class, 'Um registro não pode mudar de tenant.');

it('permite consulta global só removendo o escopo de forma explícita', function () {
    expect(Service::query()->withoutGlobalScopes()->count())->toBe(5);
});

it('restaura o tenant anterior mesmo quando o trecho falha', function () {
    $this->current->set($this->ana);

    try {
        $this->current->run($this->bia, fn () => throw new RuntimeException('falhou'));
    } catch (RuntimeException) {
        // esperado
    }

    expect($this->current->id())->toBe($this->ana->id);
});
