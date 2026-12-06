<?php

use App\Domains\Scheduling\SchedulingSettings;
use App\Http\Middleware\AgeVerified;
use App\Models\Tenant;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // Idade já confirmada por selfie: os testes de cada página não
        // passam pela verificação (ela tem os próprios testes).
        $this->withCookie(AgeVerified::COOKIE, (string) CarbonImmutable::create(2100)->getTimestamp());
    })
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/** URL absoluta no subdomínio da profissional. */
function tenantUrl(Tenant $tenant, string $path = '/'): string
{
    return 'http://'.$tenant->slug.'.'.config('platform.domain').'/'.ltrim($path, '/');
}

/**
 * Profissional com agenda pronta: segunda a sábado, 09:00-12:00 e
 * 13:00-18:00 (hora local), e já definida como tenant atual.
 *
 * @param  array<string, int|bool>  $settings  sobrescreve SchedulingSettings
 */
function agendaTenant(array $settings = [], ?string $slug = null): Tenant
{
    $tenant = TenantFactory::provisioned(slug: $slug);
    app(CurrentTenant::class)->set($tenant);

    foreach (range(1, 6) as $weekday) {
        WorkingHour::query()->create(['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00']);
        WorkingHour::query()->create(['weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '18:00']);
    }

    SchedulingSettings::save($tenant, [...SchedulingSettings::DEFAULTS, ...$settings]);

    return $tenant->refresh();
}

/** Data e hora no fuso de São Paulo, como a profissional vê. */
function local(string $datetime): CarbonImmutable
{
    return CarbonImmutable::parse($datetime, 'America/Sao_Paulo');
}

/** URL absoluta num host fixo: platform, admin, directory ou shortener. */
function hostUrl(string $host, string $path = '/'): string
{
    return 'http://'.config('platform.hosts.'.$host).'/'.ltrim($path, '/');
}
