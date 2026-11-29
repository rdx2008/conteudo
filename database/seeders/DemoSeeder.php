<?php

namespace Database\Seeders;

use App\Domains\Platform\Actions\CreateTenant;
use App\Domains\Scheduling\Availability;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\TenantStatus;
use App\Enums\WalletEntryType;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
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

        app(CurrentTenant::class)->run($tenant, function (Tenant $tenant) use ($services): void {
            foreach ($services as [$serviceName, $price, $minutes]) {
                Service::query()->create([
                    'name' => $serviceName,
                    'price_cents' => $price,
                    'duration_minutes' => $minutes,
                    'is_active' => true,
                ]);
            }

            $this->demoAgenda($tenant);
        });
    }

    /**
     * Segunda a sábado com almoço, três clientes, crédito para um deles e
     * agendamentos nos próximos dias em estados variados.
     */
    private function demoAgenda(Tenant $tenant): void
    {
        foreach (range(1, 6) as $weekday) {
            WorkingHour::query()->create(['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00']);
            WorkingHour::query()->create(['weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '19:00']);
        }

        $customers = collect([
            ['Carla Mendes', 'carla@demo.localhost', '11990000001'],
            ['Juliana Rocha', 'juliana@demo.localhost', '11990000002'],
            ['Marina Lopes', 'marina@demo.localhost', '11990000003'],
        ])->map(fn (array $c): Customer => Customer::query()->create(['name' => $c[0], 'email' => $c[1], 'phone' => $c[2]]))->values()->all();

        app(Wallet::class)->grant($customers[0], 180, now()->addDays(90), 'manual', WalletEntryType::Adjust, 'Crédito de boas-vindas');

        $service = Service::query()->orderBy('id')->firstOrFail();
        $bookings = app(BookingService::class);
        $tz = $tenant->timezone;
        // [cliente, dias à frente, origem, usa crédito]. Só a Carla tem crédito.
        $plan = [
            [1, 2, BookingSource::Site, false],
            [0, 3, BookingSource::Panel, true],
            [2, 4, BookingSource::Site, false],
        ];

        foreach ($plan as [$customerIndex, $daysAhead, $source, $useCredit]) {
            $date = CarbonImmutable::now($tz)->addDays($daysAhead);

            // Pula o domingo, sem expediente.
            if ($date->isSunday()) {
                $date = $date->addDay();
            }

            $slots = Availability::for($tenant)->slots($service, $date->toDateString());

            if ($slots === []) {
                continue;
            }

            $bookings->create(
                customer: $customers[$customerIndex],
                service: $service,
                startsAt: $slots[intdiv(count($slots), 2)],
                source: $source,
                useCredit: $useCredit,
            );
        }
    }
}
