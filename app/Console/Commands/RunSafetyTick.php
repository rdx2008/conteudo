<?php

namespace App\Console\Commands;

use App\Domains\Safety\SafetyCheckIns;
use App\Enums\TenantStatus;
use App\Models\SafetyCheck;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Contato de confiança, a cada minuto: abre o acompanhamento dos
 * atendimentos que começaram, lembra a profissional no fim e alerta o
 * contato quando ela não confirma a tempo.
 */
final class RunSafetyTick extends Command
{
    protected $signature = 'safety:tick';

    protected $description = 'Acompanha os atendimentos com contato de confiança e envia os alertas';

    public function handle(CurrentTenant $current, SafetyCheckIns $checkIns): int
    {
        $done = 0;
        $errors = 0;

        // Com o recurso ligado, ou com acompanhamento ainda aberto (desligou no meio).
        $open = SafetyCheck::query()->withoutGlobalScopes()->whereNull('ok_at')->whereNull('alerted_at')->select('tenant_id');

        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue, TenantStatus::Suspended])
            ->where(fn ($q) => $q->where('settings->safety->enabled', true)->orWhereIn('id', $open))
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($current, $checkIns, &$done, &$errors): void {
                try {
                    $done += $current->run($tenant, fn (Tenant $t): int => $checkIns->tick($t));
                } catch (Throwable $e) {
                    $errors++;
                    report($e);
                }
            });

        $this->components->info(sprintf('%d avisos de segurança, %d erros.', $done, $errors));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
