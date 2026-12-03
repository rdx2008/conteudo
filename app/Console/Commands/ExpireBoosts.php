<?php

namespace App\Console\Commands;

use App\Domains\Growth\Boosts;
use Illuminate\Console\Command;

/** Encerra os destaques vencidos do diretório. */
final class ExpireBoosts extends Command
{
    protected $signature = 'directory:expire-boosts';

    protected $description = 'Encerra os destaques pagos dos anúncios que já venceram';

    public function handle(Boosts $boosts): int
    {
        $this->components->info($boosts->expire().' destaque(s) encerrado(s).');

        return self::SUCCESS;
    }
}
