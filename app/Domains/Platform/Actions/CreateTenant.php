<?php

namespace App\Domains\Platform\Actions;

use App\Enums\DomainType;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cria uma profissional com o subdomínio da rede, o vínculo do dono e os
 * módulos do plano.
 *
 * Usado pelo seeder, pelo painel admin e, na Fase 3, pelo cadastro público.
 */
final class CreateTenant
{
    public function __invoke(
        string $name,
        User $owner,
        ?Plan $plan = null,
        ?string $slug = null,
        TenantStatus $status = TenantStatus::Pending,
    ): Tenant {
        $slug = $this->uniqueSlug($slug ?? $name);

        return DB::transaction(function () use ($name, $owner, $plan, $slug, $status): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $name,
                'slug' => $slug,
                'status' => $status,
                'plan_id' => $plan?->getKey(),
                'owner_user_id' => $owner->getKey(),
                'timezone' => config('platform.default_timezone'),
            ]);

            $tenant->members()->attach($owner->getKey(), ['role' => TenantRole::Owner->value]);

            $tenant->domains()->create([
                'host' => $slug.'.'.config('platform.domain'),
                'type' => DomainType::Subdomain,
                'is_primary' => true,
                // Subdomínio da rede não precisa de verificação de DNS.
                'verified_at' => now(),
            ]);

            $tenant->syncModules();

            return $tenant;
        });
    }

    public function uniqueSlug(string $source): string
    {
        $base = Str::slug($source);
        $base = trim(Str::limit($base, 40, ''), '-');

        if ($base === '') {
            throw ValidationException::withMessages(['slug' => 'Não foi possível gerar um endereço a partir desse nome.']);
        }

        /** @var list<string> $reserved */
        $reserved = config('platform.reserved_slugs', []);

        $slug = $base;
        $suffix = 2;

        while (in_array($slug, $reserved, true) || Tenant::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
