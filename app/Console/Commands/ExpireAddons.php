<?php

namespace App\Console\Commands;

use App\Domains\Platform\AddOns;
use Illuminate\Console\Command;

/** Encerra os serviços extras (domínio próprio) cujo período pago acabou. */
final class ExpireAddons extends Command
{
    protected $signature = 'platform:expire-addons';

    protected $description = 'Encerra os add-ons cancelados que chegaram ao fim do período pago';

    public function handle(AddOns $addons): int
    {
        $this->components->info($addons->expire().' add-on(s) encerrado(s).');

        return self::SUCCESS;
    }
}
