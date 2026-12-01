<?php

namespace App\Console\Commands;

use App\Domains\Platform\Ops\Health;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Sinal de vida do scheduler, conferido por /ops/saude. */
final class OpsHeartbeat extends Command
{
    protected $signature = 'ops:heartbeat';

    protected $description = 'Registra que o scheduler está rodando';

    public function handle(): int
    {
        Cache::forever(Health::HEARTBEAT_KEY, now()->timestamp);

        return self::SUCCESS;
    }
}
