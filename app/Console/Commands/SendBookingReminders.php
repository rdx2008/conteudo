<?php

namespace App\Console\Commands;

use App\Domains\Messaging\Engagement;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Lembretes de agendamento com link de confirmação (escopo T15),
 * a cada 15 minutos. Cada profissional roda isolada.
 */
final class SendBookingReminders extends Command
{
    protected $signature = 'messaging:reminders';

    protected $description = 'Envia os lembretes de agendamento com link de confirmação de presença';

    public function handle(CurrentTenant $current, Engagement $engagement): int
    {
        $sent = 0;
        $errors = 0;

        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue])
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($current, $engagement, &$sent, &$errors): void {
                try {
                    $sent += $current->run($tenant, fn (Tenant $t): int => $engagement->sendReminders($t));
                } catch (Throwable $e) {
                    $errors++;
                    report($e);
                }
            });

        $this->components->info(sprintf('%d lembretes enviados, %d erros.', $sent, $errors));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
