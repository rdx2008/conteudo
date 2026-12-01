<?php

namespace Database\Seeders;

use App\Domains\Platform\Actions\CreateTenant;
use App\Domains\Scheduling\Availability;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\TenantStatus;
use App\Enums\WalletEntryType;
use App\Models\Booking;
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
            $this->demoHistory($tenant);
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

    /**
     * Histórico dos últimos 60 dias para o dashboard e os relatórios não
     * abrirem vazios: atendimentos concluídos, alguns cancelados e faltas.
     * Determinístico (semente fixa) para o staging ficar sempre igual.
     */
    private function demoHistory(Tenant $tenant): void
    {
        mt_srand(crc32($tenant->slug));

        $services = Service::query()->orderBy('id')->get()->all();
        $customers = Customer::query()->orderBy('id')->get()->all();
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        foreach (range(60, 1) as $daysAgo) {
            $day = $today->subDays($daysAgo);

            if ($day->isSunday()) {
                continue;
            }

            $count = mt_rand(0, 3);

            for ($n = 1; $n <= $count; $n++) {
                $service = $services[mt_rand(0, count($services) - 1)];
                $startsAt = $day->setTime(9 + ($n - 1) * 3, 0);
                $roll = mt_rand(1, 100);
                $status = match (true) {
                    $roll <= 82 => BookingStatus::Completed,
                    $roll <= 94 => BookingStatus::Cancelled,
                    default => BookingStatus::NoShow,
                };

                Booking::query()->create([
                    'customer_id' => $customers[mt_rand(0, count($customers) - 1)]->id,
                    'service_id' => $service->id,
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->addMinutes($service->duration_minutes),
                    'status' => $status,
                    'payment_status' => $status === BookingStatus::Completed ? PaymentStatus::Paid : PaymentStatus::Unpaid,
                    'price_cents' => $service->price_cents,
                    'paid_cents' => $status === BookingStatus::Completed ? $service->price_cents : 0,
                    'source' => mt_rand(0, 1) === 1 ? BookingSource::Site : BookingSource::Panel,
                    'cancel_reason' => $status === BookingStatus::Cancelled ? 'Cancelado pela cliente' : null,
                ]);
            }
        }

        mt_srand();
    }
}
