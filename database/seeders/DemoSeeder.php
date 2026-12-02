<?php

namespace Database\Seeders;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Directory\DirectoryReviews;
use App\Domains\Growth\Boosts;
use App\Domains\Platform\Actions\CreateTenant;
use App\Domains\Scheduling\Availability;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\ListingStatus;
use App\Enums\PaymentStatus;
use App\Enums\TenantStatus;
use App\Enums\WalletEntryType;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DirectoryListing;
use App\Models\DirectoryReview;
use App\Models\MassageType;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

        // Só o plano Completo tem o diretório: a Ana e mais algumas para a
        // vitrine não abrir com um único perfil.
        $this->demoListing('ana', ['hue' => 38, 'boost' => 7]);

        foreach (self::DIRECTORY_PROFILES as $slug => $profile) {
            $this->demoTenant($slug, $profile['name'], 'Completo', [
                ['Relaxante', $profile['price'], 60],
                ['Pedras Quentes', $profile['price'] + 8000, 90],
            ]);
            $this->demoListing($slug, $profile);
        }
    }

    /**
     * Profissionais de demonstração do diretório. As fotos são retratos
     * abstratos gerados na hora (sem pessoas reais).
     *
     * @var array<string, array<string, mixed>>
     */
    private const DIRECTORY_PROFILES = [
        'carol' => ['name' => 'Carol Mendes', 'city' => 'Sorocaba', 'state' => 'SP', 'neighborhood' => 'Centro', 'price' => 15000, 'hue' => 345, 'verified' => true, 'available' => true, 'photos' => 4],
        'duda' => ['name' => 'Duda Lima', 'city' => 'Sorocaba', 'state' => 'SP', 'neighborhood' => 'Campolim', 'price' => 12000, 'hue' => 28, 'verified' => false, 'available' => false, 'photos' => 3],
        'elis' => ['name' => 'Elis Prado', 'city' => 'Sorocaba', 'state' => 'SP', 'neighborhood' => 'Jardim Europa', 'price' => 22000, 'hue' => 280, 'verified' => true, 'available' => false, 'photos' => 5],
        'fabi' => ['name' => 'Fabi Rocha', 'city' => 'São Paulo', 'state' => 'SP', 'neighborhood' => 'Moema', 'price' => 28000, 'hue' => 200, 'verified' => false, 'available' => true, 'photos' => 3],
        'gabi' => ['name' => 'Gabi Torres', 'city' => 'São Paulo', 'state' => 'SP', 'neighborhood' => 'Jardins', 'price' => 35000, 'hue' => 15, 'verified' => true, 'available' => true, 'photos' => 6, 'boost' => 15],
        'helo' => ['name' => 'Helô Castro', 'city' => 'Campinas', 'state' => 'SP', 'neighborhood' => 'Cambuí', 'price' => 18000, 'hue' => 160, 'verified' => true, 'available' => false, 'photos' => 4],
    ];

    /**
     * Anúncio publicado no diretório, com valores, características,
     * verificação, fotos e avaliações aprovadas de atendimentos concluídos.
     * Idempotente: não mexe num anúncio que já tenha cidade.
     *
     * @param  array<string, mixed>  $profile
     */
    private function demoListing(string $slug, array $profile = []): void
    {
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null) {
            return;
        }

        // Número fictício para o botão de contato aparecer na vitrine.
        if (blank($tenant->whatsapp)) {
            $tenant->forceFill(['whatsapp' => '1599'.str_pad((string) (crc32($slug) % 10000000), 7, '0', STR_PAD_LEFT)])->save();
        }

        app(CurrentTenant::class)->run($tenant, function (Tenant $tenant) use ($profile): void {
            $listings = app(DirectoryListings::class);
            $listing = $listings->forTenant($tenant);

            if ($listing->city_id !== null) {
                return;
            }

            $listings->save($listing, [
                'title' => $tenant->name,
                'tagline' => 'Massagem relaxante e terapêutica em ambiente climatizado, com hora marcada.',
                'description' => "Atendo com calma e pontualidade, em espaço próprio, com estacionamento ao lado.\n\nTrabalho com óleos neutros e música ambiente. Me conte no agendamento se tem alguma região de dor ou preferência de pressão.",
                'city' => (string) ($profile['city'] ?? 'Sorocaba'),
                'state' => (string) ($profile['state'] ?? 'SP'),
                'neighborhood' => (string) ($profile['neighborhood'] ?? 'Centro'),
                'types' => array_values(array_map(fn ($id): int => (int) $id, MassageType::query()->orderBy('sort_order')->limit(3)->pluck('id')->all())),
                'prices' => [],
                'specs' => [
                    ['label' => 'Formação', 'value' => 'Massoterapia (técnico)'],
                    ['label' => 'Experiência', 'value' => '8 anos'],
                    ['label' => 'Idiomas', 'value' => 'Português e espanhol'],
                    ['label' => 'Ambiente', 'value' => 'Climatizado'],
                    ['label' => 'Estacionamento', 'value' => 'Conveniado'],
                    ['label' => 'Atendimento', 'value' => 'Só com hora marcada'],
                ],
                'service_locations' => ['espaco', 'hotel', 'empresa'],
                'payment_methods' => ['pix', 'cartao', 'dinheiro'],
            ]);

            $hue = (int) ($profile['hue'] ?? 38);
            $photos = (int) ($profile['photos'] ?? 4);
            $listing->forceFill([
                'cover_path' => $this->demoPhoto($tenant, $hue, 0) ?: null,
                'photos' => array_values(array_filter(array_map(fn (int $i): string => $this->demoPhoto($tenant, $hue + $i * 14, $i), range(1, $photos - 1)))),
                'status' => ListingStatus::Published,
                'published_at' => now()->subDays(random_int(1, 40)),
                'verified_at' => ($profile['verified'] ?? true) ? now() : null,
                'available_until' => ($profile['available'] ?? false) ? now()->addHours(DirectoryListing::AVAILABLE_HOURS) : null,
            ])->save();

            // Destaque de cortesia, histórico de visitas e agendamentos vindos do diretório.
            if (($profile['boost'] ?? 0) > 0) {
                app(Boosts::class)->grantCourtesy($listing, (int) $profile['boost']);
            }

            $this->demoStats($listing);

            $reviews = app(DirectoryReviews::class);
            $comments = [
                [5, 'Pontual e muito atenciosa. Saí outra pessoa.'],
                [5, 'Ambiente limpo e tranquilo. Já marquei a próxima.'],
                [4, 'Ótima massagem, só achei a vaga de estacionamento difícil.'],
            ];

            $completed = Booking::query()->where('status', BookingStatus::Completed)->where('starts_at', '>', now()->subDays(DirectoryReview::WINDOW_DAYS - 1))->latest('starts_at')->get()->unique('customer_id')->take(count($comments))->values();

            foreach ($completed as $i => $booking) {
                if ($reviews->reviewableBooking($listing, $booking->manage_token) === null) {
                    continue;
                }

                $review = $reviews->submit($listing, $booking, $comments[$i][0], $comments[$i][1]);
                $reviews->approve($review);
            }
        });
    }

    /**
     * 30 dias de visitas e contatos, mais visitas à noite, e alguns
     * agendamentos marcados como vindos do diretório.
     */
    private function demoStats(DirectoryListing $listing): void
    {
        mt_srand(crc32('stats'.$listing->id));
        $today = now((string) config('platform.default_timezone'))->startOfDay();
        $rows = [];

        for ($d = 0; $d < 30; $d++) {
            foreach ([10, 13, 16, 19, 20, 21, 22] as $hour) {
                $views = mt_rand(0, $hour >= 19 ? 9 : 4);

                if ($views === 0) {
                    continue;
                }

                $rows[] = [
                    'directory_listing_id' => $listing->id,
                    'day' => $today->subDays($d)->toDateString(),
                    'hour' => $hour,
                    'views' => $views,
                    'whatsapp_clicks' => (int) floor($views * mt_rand(0, 40) / 100),
                    'booking_clicks' => (int) floor($views * mt_rand(0, 25) / 100),
                ];
            }
        }

        mt_srand();
        DB::table('listing_stats')->where('directory_listing_id', $listing->id)->delete();
        DB::table('listing_stats')->insert($rows);

        Booking::query()->where('status', BookingStatus::Completed)->whereNull('origin')->latest('starts_at')->limit(6)->get()
            ->each(fn (Booking $b) => $b->forceFill(['origin' => 'diretorio'])->save());
    }

    /**
     * Retrato abstrato (degradê com silhueta suave) em tom dourado ou
     * colorido pelo matiz. Serve só para a vitrine de demonstração.
     */
    private function demoPhoto(Tenant $tenant, int $hue, int $index): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return '';
        }

        [$w, $h] = [600, 800];
        $img = imagecreatetruecolor($w, $h);

        $rgb = function (int $hue, float $sat, float $light) use ($img): int {
            $hue = (($hue % 360) + 360) % 360 / 360;
            $q = $light < .5 ? $light * (1 + $sat) : $light + $sat - $light * $sat;
            $p = 2 * $light - $q;
            $c = fn (float $t): int => max(0, min(255, (int) round(255 * match (true) {
                ($t = $t - floor($t)) < 1 / 6 => $p + ($q - $p) * 6 * $t,
                $t < 1 / 2 => $q,
                $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
                default => $p,
            })));

            return (int) imagecolorallocate($img, $c($hue + 1 / 3), $c($hue), $c($hue - 1 / 3));
        };

        // Fundo: degradê vertical do tom claro (topo) ao quase preto.
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            imageline($img, 0, $y, $w, $y, $rgb($hue + (int) ($t * 25), .55 - $t * .2, .42 - $t * .36));
        }

        // Silhueta: cabeça e ombros, só uma sugestão de retrato.
        $body = $rgb($hue + 10, .35, .13);
        $shift = ($index % 3 - 1) * 40;
        imagefilledellipse($img, $w / 2 + $shift, 330, 190, 240, $body);
        imagefilledellipse($img, $w / 2 + $shift, 800, 560, 620, $body);

        for ($i = 0; $i < 3; $i++) {
            imagefilter($img, IMG_FILTER_GAUSSIAN_BLUR);
        }

        ob_start();
        imagejpeg($img, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        $path = 'anuncios/'.$tenant->id.'/demo-'.$index.'-'.substr(md5($tenant->slug.$hue), 0, 6).'.jpg';
        Storage::disk('public')->put($path, $bytes);

        return $path;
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
        ])->map(function (array $c): Customer {
            $customer = Customer::query()->create(['name' => $c[0], 'email' => $c[1], 'phone' => $c[2]]);
            // Aceitaram avisos por WhatsApp: a vitrine de campanhas tem para quem enviar.
            $customer->forceFill(['whatsapp_consent_at' => now(), 'whatsapp_consent_source' => 'demo'])->save();

            return $customer;
        })->values()->all();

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
