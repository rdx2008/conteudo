<?php

use App\Domains\Platform\Actions\RegisterTenant;
use App\Domains\Platform\Ops\DatabaseBackup;
use App\Domains\Platform\Ops\Health;
use App\Domains\Platform\TransitionCoupon;
use App\Enums\BookingStatus;
use App\Enums\CouponType;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlatformSeeder;
use Filament\Facades\Filament;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Fase 9 (lançamento): cupom de transição, hardening, monitoramento,
| backup validado e dados de demonstração.
*/

describe('cupom de transição', function () {
    it('gera código de uso único, restrito ao e-mail e auditado', function () {
        $coupon = app(TransitionCoupon::class)->issue('  Ana@Exemplo.com ', CouponType::Trial, 30, 60, 'Ana do WordPress');

        expect($coupon->code)->toStartWith(TransitionCoupon::PREFIX)
            ->and(strlen($coupon->code))->toBe(strlen(TransitionCoupon::PREFIX) + 6)
            ->and($coupon->restricted_email)->toBe('ana@exemplo.com')
            ->and($coupon->max_uses)->toBe(1)
            ->and($coupon->valid_until?->isFuture())->toBeTrue()
            ->and(AuditLog::query()->where('action', 'coupon.transition')->where('entity_id', $coupon->id)->exists())->toBeTrue();
    });

    it('recusa o cupom para outro e-mail e aceita para o e-mail certo', function () {
        $coupon = app(TransitionCoupon::class)->issue('ana@exemplo.com', CouponType::Percent, 50);
        $today = CarbonImmutable::today();

        expect(fn () => RegisterTenant::findUsable($coupon->code, $today, 'outra@exemplo.com'))
            ->toThrow(ValidationException::class);

        expect(RegisterTenant::findUsable(strtolower($coupon->code), $today, 'ANA@exemplo.com')->id)->toBe($coupon->id)
            // Prévia sem e-mail (tela de cadastro) mostra o benefício.
            ->and(RegisterTenant::findUsable($coupon->code, $today)->id)->toBe($coupon->id);
    });

    it('bloqueia o cadastro com e-mail diferente do cupom', function () {
        $plan = Plan::factory()->create(['is_active' => true]);
        $coupon = app(TransitionCoupon::class)->issue('ana@exemplo.com', CouponType::Trial, 30);

        $this->post(hostUrl('platform', 'seja-profissional'), [
            'plan_id' => $plan->id,
            'business_name' => 'Outra Pessoa',
            'owner_name' => 'Outra',
            'email' => 'outra@exemplo.com',
            'password' => 'senha-forte-123',
            'password_confirmation' => 'senha-forte-123',
            'whatsapp' => '(11) 99999-0000',
            'document' => '529.982.247-25',
            'slug' => 'outra-pessoa',
            'terms' => '1',
            'coupon' => $coupon->code,
        ])->assertSessionHasErrors('coupon');

        expect($coupon->refresh()->used_count)->toBe(0)
            ->and(Tenant::query()->where('slug', 'outra-pessoa')->exists())->toBeFalse();
    });

    it('o admin gera o cupom pelo botão da lista de cupons', function () {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListCoupons::class)
            ->callAction('transition', data: [
                'email' => 'bia@exemplo.com',
                'note' => 'Bia do WordPress',
                'type' => CouponType::Trial->value,
                'value' => 45,
                'valid_days' => 30,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $coupon = Coupon::query()->where('restricted_email', 'bia@exemplo.com')->firstOrFail();
        expect($coupon->value)->toBe(45)
            ->and($coupon->type)->toBe(CouponType::Trial)
            ->and($coupon->note)->toBe('Bia do WordPress');
    });

    it('recusa percentual acima de 100', function () {
        app(TransitionCoupon::class)->issue('ana@exemplo.com', CouponType::Percent, 150);
    })->throws(InvalidArgumentException::class);
});

describe('hardening', function () {
    it('envia cabeçalhos de segurança', function () {
        config(['services.jitsi.url' => 'https://meet.exemplo.com/']);

        $response = $this->get(hostUrl('platform'));

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        expect($response->headers->get('Permissions-Policy'))
            ->toContain('camera=(self "https://meet.exemplo.com")')
            ->toContain('geolocation=()');
    });

    it('exige 2FA do super admin quando ligado', function () {
        $admin = User::factory()->create(['is_super_admin' => true]);

        $panel = Filament::getPanel('admin');

        // A exigência entra no registro das rotas (no boot, com o .env).
        config(['platform.admin_mfa_required' => true]);
        expect($panel->isMultiFactorAuthenticationRequired())->toBeTrue()
            ->and($panel->getMultiFactorAuthenticationProviders())->toHaveKey('app');

        config(['platform.admin_mfa_required' => false]);
        expect($panel->isMultiFactorAuthenticationRequired())->toBeFalse();
        $this->actingAs($admin)->get(hostUrl('admin'))->assertOk();
    });

    it('guarda o segredo do 2FA criptografado', function () {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $admin->saveAppAuthenticationSecret('SEGREDOTOTP');
        $admin->saveAppAuthenticationRecoveryCodes(['a1', 'b2']);

        $raw = DB::table('users')->where('id', $admin->id)->value('app_authentication_secret');

        expect($raw)->not->toContain('SEGREDOTOTP')
            ->and($admin->refresh()->getAppAuthenticationSecret())->toBe('SEGREDOTOTP')
            ->and($admin->getAppAuthenticationRecoveryCodes())->toBe(['a1', 'b2'])
            ->and($admin->toArray())->not->toHaveKey('app_authentication_secret');
    });
});

describe('monitoramento', function () {
    it('esconde /ops/saude sem token válido', function () {
        $this->get(hostUrl('platform', 'ops/saude'))->assertNotFound();

        config(['platform.ops.health_token' => 'token-do-monitor']);
        $this->get(hostUrl('platform', 'ops/saude'), ['Authorization' => 'Bearer errado'])->assertNotFound();
    });

    it('responde 503 com o scheduler parado e 200 depois do sinal', function () {
        config(['platform.ops.health_token' => 'token-do-monitor']);
        $auth = ['Authorization' => 'Bearer token-do-monitor'];

        $this->get(hostUrl('platform', 'ops/saude'), $auth)
            ->assertStatus(503)
            ->assertJsonPath('ok', false);

        $this->artisan('ops:heartbeat')->assertSuccessful();

        $this->get(hostUrl('platform', 'ops/saude'), $auth)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonFragment(['name' => 'scheduler', 'ok' => true]);

        $this->travel(10)->minutes();
        $this->get(hostUrl('platform', 'ops/saude'), $auth)->assertStatus(503);
    });

    it('acusa backup atrasado quando o backup está ligado', function () {
        config(['platform.backup.enabled' => true]);
        $this->artisan('ops:heartbeat');

        $backup = fn (): array => collect(app(Health::class)->checks())->firstWhere('name', 'backup');

        expect($backup()['ok'])->toBeFalse();

        Cache::forever(Health::BACKUP_KEY, ['at' => now()->subHours(2)->timestamp, 'bytes' => 1024]);
        expect($backup()['ok'])->toBeTrue();

        Cache::forever(Health::BACKUP_KEY, ['at' => now()->subHours(40)->timestamp, 'bytes' => 1024]);
        expect($backup()['ok'])->toBeFalse();
    });
});

function fakePostgresTools(string $restoreList): void
{
    Process::fake(function (PendingProcess $process) use ($restoreList) {
        $cmd = (array) $process->command;

        if ($cmd[0] === 'pg_dump') {
            $file = substr((string) collect($cmd)->first(fn ($a) => str_starts_with((string) $a, '--file=')), 7);
            file_put_contents($file, 'PGDMP-conteudo-falso');

            return Process::result();
        }

        if ($cmd[0] === 'pg_restore' && in_array('--list', $cmd, true)) {
            return Process::result($restoreList);
        }

        if ($cmd[0] === 'psql') {
            return Process::result("3\n");
        }

        return Process::result();
    });
}

function restoreListWith(array $tables): string
{
    return collect($tables)
        ->map(fn (string $t, int $i): string => (3000 + $i).'; 0 16400 TABLE DATA public '.$t.' mbp')
        ->implode("\n");
}

describe('backup', function () {
    beforeEach(function () {
        Storage::fake('backups');
        config([
            'platform.backup.disk' => 'backups',
            'platform.backup.path' => 'backups/db',
            'platform.backup.connection' => 'pgsql',
            'database.connections.pgsql.database' => 'mbp',
            'database.connections.pgsql.password' => 'senha-do-banco',
        ]);
    });

    it('gera o dump, envia para o disco e apaga os vencidos', function () {
        fakePostgresTools('');
        Storage::disk('backups')->put('backups/db/2020-01-01_030000.dump', 'velho');

        $this->artisan('backup:database')->assertSuccessful();

        $files = Storage::disk('backups')->files('backups/db');
        expect($files)->toHaveCount(1)
            ->and($files[0])->not->toContain('2020-01-01')
            ->and(Storage::disk('backups')->get($files[0]))->toBe('PGDMP-conteudo-falso')
            ->and(Cache::get(Health::BACKUP_KEY)['bytes'])->toBe(strlen('PGDMP-conteudo-falso'));

        // Senha do banco vai por variável de ambiente, nunca na linha de comando.
        Process::assertRan(fn (PendingProcess $p): bool => ($p->command[0] ?? null) === 'pg_dump'
            && ! str_contains(implode(' ', (array) $p->command), 'senha-do-banco')
            && ($p->environment['PGPASSWORD'] ?? null) === 'senha-do-banco');
    });

    it('valida o último dump e restaura no banco de teste', function () {
        fakePostgresTools(restoreListWith(DatabaseBackup::REQUIRED_TABLES));
        config(['platform.backup.verify_database' => 'mbp_restore_test']);
        Storage::disk('backups')->put('backups/db/2026-11-29_053000.dump', 'antigo');
        Storage::disk('backups')->put('backups/db/2026-11-30_053000.dump', 'novo');

        $this->artisan('backup:verify --restore')
            ->expectsOutputToContain('2026-11-30_053000.dump')
            ->expectsOutputToContain('Backup válido')
            ->assertSuccessful();

        expect(Cache::get(Health::BACKUP_VERIFY_KEY)['tenants'])->toBe(3);
        Process::assertRan(fn (PendingProcess $p): bool => in_array('--dbname=mbp_restore_test', (array) $p->command, true));
    });

    it('falha quando o dump não traz as tabelas principais', function () {
        fakePostgresTools(restoreListWith(['users']));
        Storage::disk('backups')->put('backups/db/2026-11-30_053000.dump', 'incompleto');

        $this->artisan('backup:verify')->assertFailed();
        expect(Cache::get(Health::BACKUP_VERIFY_KEY))->toBeNull();
    });

    it('não restaura por cima do banco de produção', function () {
        fakePostgresTools(restoreListWith(DatabaseBackup::REQUIRED_TABLES));
        config(['platform.backup.verify_database' => 'mbp']);
        Storage::disk('backups')->put('backups/db/2026-11-30_053000.dump', 'novo');

        $this->artisan('backup:verify --restore')->assertFailed();
        Process::assertDidntRun(fn (PendingProcess $p): bool => in_array('--clean', (array) $p->command, true));
    });
});

it('o checklist de lançamento aponta o que falta fora de produção', function () {
    $this->artisan('platform:launch-check')
        ->expectsOutputToContain('APP_ENV=production')
        ->expectsOutputToContain('pendente(s) antes do lançamento')
        ->assertFailed();
});

it('o seeder de demonstração traz agenda e histórico', function () {
    config(['platform.seed_admin.password' => 'senha-de-teste-123']);

    $this->seed([PlatformSeeder::class, DemoSeeder::class]);

    $ana = Tenant::query()->where('slug', 'ana')->firstOrFail();
    $past = Booking::query()->withoutGlobalScope(TenantScope::class)
        ->where('tenant_id', $ana->id)
        ->where('starts_at', '<', now());

    expect((clone $past)->where('status', BookingStatus::Completed)->count())->toBeGreaterThan(20)
        ->and((clone $past)->where('status', BookingStatus::Cancelled)->exists())->toBeTrue()
        ->and(Booking::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $ana->id)->where('starts_at', '>', now())->exists())->toBeTrue();

    // Rodar de novo não duplica.
    $count = Booking::query()->withoutGlobalScope(TenantScope::class)->count();
    $this->seed(DemoSeeder::class);
    expect(Booking::query()->withoutGlobalScope(TenantScope::class)->count())->toBe($count);
});
