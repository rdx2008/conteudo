<?php

namespace App\Console\Commands;

use App\Domains\Messaging\Engagement;
use App\Domains\Messaging\MessagingSettings;
use App\Domains\Messaging\PlatformNotifier;
use App\Enums\Module;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Relatório mensal da profissional (escopo T15), dia 1º às 09:00:
 * atendimentos, faturamento, faltas e cliente mais frequente do mês
 * anterior, pelo WhatsApp da agência (ou e-mail).
 */
final class SendMonthlyReports extends Command
{
    protected $signature = 'messaging:monthly-report {--tenant= : Só esta profissional (id)}';

    protected $description = 'Envia o resumo do mês anterior para cada profissional';

    public function handle(CurrentTenant $current, Engagement $engagement, PlatformNotifier $notifier): int
    {
        $sent = 0;
        $errors = 0;

        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue])
            ->when($this->option('tenant'), fn ($q, $id) => $q->whereKey((int) $id))
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($current, $engagement, $notifier, &$sent, &$errors): void {
                if (! MessagingSettings::for($tenant)->monthlyReport() || ! $tenant->hasModule(Module::Scheduling)) {
                    return;
                }

                try {
                    $stats = $current->run($tenant, fn (Tenant $t): array => $engagement->monthlyStats($t));
                    $notifier->monthlyReport($tenant, $stats);
                    $sent++;
                } catch (Throwable $e) {
                    $errors++;
                    report($e);
                }
            });

        $this->components->info(sprintf('%d relatórios enviados, %d erros.', $sent, $errors));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
