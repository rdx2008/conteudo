<?php

namespace Database\Factories;

use App\Domains\Platform\Actions\CreateTenant;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Para ter subdomínio, dono e módulos, prefira TenantFactory::provisioned()
 * em vez de Tenant::factory()->create().
 *
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $name = fake()->unique()->name();

        return [
            'name' => $name,
            'slug' => str($name)->slug()->append('-'.fake()->unique()->numberBetween(100, 99999))->toString(),
            'status' => TenantStatus::Active,
            'timezone' => 'America/Sao_Paulo',
        ];
    }

    /**
     * Cria pelo fluxo real (CreateTenant): dono, subdomínio e módulos.
     */
    public static function provisioned(
        ?Plan $plan = null,
        ?string $slug = null,
        TenantStatus $status = TenantStatus::Active,
        ?User $owner = null,
    ): Tenant {
        $owner ??= User::factory()->create();
        $plan ??= Plan::factory()->create();

        return app(CreateTenant::class)(
            name: $slug !== null ? ucfirst($slug) : fake()->name(),
            owner: $owner,
            plan: $plan,
            slug: $slug,
            status: $status,
        );
    }
}
