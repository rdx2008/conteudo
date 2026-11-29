<?php

namespace App\Console\Commands;

use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\Wallet;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rotinas da agenda de todas as profissionais (escopo, seção 10):
 * - expirar agendamentos com prazo de pagamento vencido;
 * - liberar pendentes sem aprovação depois do prazo configurado;
 * - zerar lotes de crédito vencidos (só com --wallet).
 *
 * Cada tenant roda isolado: o erro de um não impede os outros.
 */
final class RunSchedulingMaintenance extends Command
{
    protected $signature = 'scheduling:maintenance {--wallet : Também expira lotes de crédito vencidos}';

    protected $description = 'Expira pagamentos vencidos, libera pendentes e vence créditos';

    public function handle(CurrentTenant $current): int
    {
        $totals = ['expired' => 0, 'released' => 0, 'lots' => 0, 'errors' => 0];

        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue, TenantStatus::Suspended])
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($current, &$totals): void {
                try {
                    $current->run($tenant, function () use (&$totals): void {
                        $bookings = app(BookingService::class);
                        $totals['expired'] += $bookings->expireUnpaid();
                        $totals['released'] += $bookings->releaseStalePending();

                        if ($this->option('wallet')) {
                            $totals['lots'] += app(Wallet::class)->expireLots();
                        }
                    });
                } catch (Throwable $e) {
                    $totals['errors']++;
                    report($e);
                    $this->components->error("Tenant {$tenant->id}: {$e->getMessage()}");
                }
            });

        $this->components->info(sprintf(
            '%d expirados, %d liberados, %d lotes vencidos, %d erros.',
            $totals['expired'],
            $totals['released'],
            $totals['lots'],
            $totals['errors'],
        ));

        return $totals['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
