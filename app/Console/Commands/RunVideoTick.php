<?php

namespace App\Console\Commands;

use App\Domains\Video\VideoSessions;
use App\Enums\TenantStatus;
use App\Enums\VideoSessionStatus;
use App\Models\Tenant;
use App\Models\VideoSession;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Monitor das sessões de vídeo, a cada minuto (escopo, seção 10): lobby
 * estourado, fim da duração e abandono. A sala também aplica as mesmas
 * regras a cada sinal; esta rotina cobre quem fechou a aba.
 */
final class RunVideoTick extends Command
{
    protected $signature = 'video:tick';

    protected $description = 'Encerra sessões de vídeo por tempo, ausência ou abandono';

    public function handle(CurrentTenant $current, VideoSessions $sessions): int
    {
        $closed = 0;
        $errors = 0;

        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue, TenantStatus::Suspended])
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($current, $sessions, &$closed, &$errors): void {
                $current->run($tenant, function () use ($sessions, &$closed, &$errors): void {
                    VideoSession::query()
                        ->with('booking')
                        ->whereIn('status', [VideoSessionStatus::Scheduled->value, VideoSessionStatus::Started->value])
                        ->where('scheduled_start', '<=', CarbonImmutable::now()->utc())
                        ->limit(500)
                        ->get()
                        ->each(function (VideoSession $session) use ($sessions, &$closed, &$errors): void {
                            try {
                                if (! $sessions->tick($session)->status->isOpen()) {
                                    $closed++;
                                }
                            } catch (Throwable $e) {
                                $errors++;
                                report($e);
                            }
                        });
                });
            });

        $this->components->info(sprintf('%d sessões encerradas, %d erros.', $closed, $errors));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
