<?php

namespace Database\Seeders;

use App\Domains\Platform\Actions\CreateTenant;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;

/**
 * Duas profissionais de demonstração para desenvolvimento e staging.
 *
 * Acessos (senha "password", só fora de produção):
 *   http://ana.plataforma.localhost:8000/painel  ana@demo.localhost  (plano Completo)
 *   http://bia.plataforma.localhost:8000/painel  bia@demo.localhost  (plano Essencial)
 *   http://admin.plataforma.localhost:8000/admin admin@plataforma.localhost
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->demoTenant('ana', 'Ana Terapias', 'Completo', [
            ['Relaxante', 18000, 60],
            ['Pedras Quentes', 26000, 90],
            ['Drenagem Linfática', 22000, 60],
        ]);

        $this->demoTenant('bia', 'Bia Massoterapia', 'Essencial', [
            ['Shiatsu', 16000, 60],
            ['Modeladora', 20000, 60],
        ]);
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int}>  $services
     */
    private function demoTenant(string $slug, string $name, string $planName, array $services): void
    {
        if (Tenant::query()->where('slug', $slug)->exists()) {
            return;
        }

        $owner = User::query()->firstOrCreate(
            ['email' => $slug.'@demo.localhost'],
            ['name' => $name, 'password' => 'password', 'email_verified_at' => now()],
        );

        $tenant = app(CreateTenant::class)(
            name: $name,
            owner: $owner,
            plan: Plan::query()->where('name', $planName)->firstOrFail(),
            slug: $slug,
            status: TenantStatus::Active,
        );

        app(CurrentTenant::class)->run($tenant, function () use ($services): void {
            foreach ($services as [$serviceName, $price, $minutes]) {
                Service::query()->create([
                    'name' => $serviceName,
                    'price_cents' => $price,
                    'duration_minutes' => $minutes,
                    'is_active' => true,
                ]);
            }
        });
    }
}
