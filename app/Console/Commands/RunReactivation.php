<?php

namespace App\Console\Commands;

use App\Domains\Messaging\Campaigns;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Convites para clientes que sumiram (Fase 11), uma vez por dia, só para
 * as profissionais que ligaram a reativação. Cada uma roda isolada.
 */
final class RunReactivation extends Command
{
    protected $signature = 'messaging:reactivation';

    protected $description = 'Convida para voltar as clientes que sumiram, de quem ligou a reativação';

    public function handle(CurrentTenant $current, Campaigns $campaigns): int
    {
        $sent = 0;
        $errors = 0;

        Tenant::query()
            ->where('status', TenantStatus::Active)
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($current, $campaigns, &$sent, &$errors): void {
                try {
                    $sent += $current->run($tenant, fn (Tenant $t): int => $campaigns->reactivate($t));
                } catch (Throwable $e) {
                    $errors++;
                    report($e);
                }
            });

        $this->components->info(sprintf('%d convites enviados, %d erros.', $sent, $errors));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
