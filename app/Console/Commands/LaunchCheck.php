<?php

namespace App\Console\Commands;

use App\Domains\Platform\Ops\Health;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Checklist de lançamento (Fase 9): roda no container de produção antes
 * de abrir para a primeira profissional. Não mostra valores de segredo.
 *
 *   php artisan platform:launch-check
 */
final class LaunchCheck extends Command
{
    protected $signature = 'platform:launch-check';

    protected $description = 'Confere configuração, segurança, backup e monitoramento antes do lançamento';

    /** @var list<array{0: string, 1: bool, 2: string}> */
    private array $rows = [];

    public function handle(Health $health): int
    {
        $this->item('APP_ENV=production', app()->isProduction(), (string) config('app.env'));
        $this->item('APP_DEBUG desligado', ! config('app.debug'), config('app.debug') ? 'ligado' : 'ok');
        $this->item('APP_URL em HTTPS', str_starts_with((string) config('app.url'), 'https://'), (string) config('app.url'));
        $this->item('Cookie de sessão seguro', (bool) config('session.secure'), 'SESSION_SECURE_COOKIE');
        $this->item('Sessão, cache e fila no Redis', config('session.driver') === 'redis' && config('cache.default') === 'redis' && config('queue.default') === 'redis', config('session.driver').' / '.config('cache.default').' / '.config('queue.default'));
        $this->item('E-mail real configurado', ! in_array(config('mail.default'), ['log', 'array'], true), (string) config('mail.default'));
        $this->item('Segredos obrigatórios', $this->callSilently('platform:check-secrets') === self::SUCCESS, 'platform:check-secrets');
        $this->item('2FA obrigatório no admin', (bool) config('platform.admin_mfa_required'), 'ADMIN_MFA_REQUIRED');

        $admins = User::query()->where('is_super_admin', true)->get();
        $this->item('Super admin com 2FA ativo', $admins->isNotEmpty() && $admins->every(fn (User $u): bool => filled($u->app_authentication_secret)), $admins->count().' admin(s)');
        $this->item('Senha inicial do seed removida', blank(config('platform.seed_admin.password')), 'SEED_ADMIN_PASSWORD');
        $this->item('Planos ativos', Plan::query()->where('is_active', true)->exists(), Plan::query()->where('is_active', true)->count().' plano(s)');
        $this->item('Sem dados de demonstração', ! User::query()->where('email', 'like', '%@demo.localhost')->exists(), 'contas @demo.localhost');
        $this->item('Token do monitor', filled(config('platform.ops.health_token')), 'OPS_HEALTH_TOKEN');
        $this->item('Backup habilitado', (bool) config('platform.backup.enabled'), 'BACKUP_ENABLED');
        $this->item('Backup verificado', is_array(Cache::get(Health::BACKUP_VERIFY_KEY)), 'php artisan backup:verify --restore');

        foreach ($health->checks() as $c) {
            $this->item('Saúde: '.$c['name'], $c['ok'], $c['detail']);
        }

        $failed = 0;
        $this->newLine();

        foreach ($this->rows as [$label, $ok, $detail]) {
            $failed += $ok ? 0 : 1;
            $this->components->twoColumnDetail(($ok ? '<fg=green>✓</>' : '<fg=red>✗</>').' '.$label, $detail);
        }

        $this->newLine();

        if ($failed > 0) {
            $this->components->error($failed.' item(ns) pendente(s) antes do lançamento.');

            return self::FAILURE;
        }

        $this->components->info('Tudo pronto para o lançamento.');

        return self::SUCCESS;
    }

    private function item(string $label, bool $ok, string $detail): void
    {
        $this->rows[] = [$label, $ok, $detail];
    }
}
