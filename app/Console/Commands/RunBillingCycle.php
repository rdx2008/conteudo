<?php

namespace App\Console\Commands;

use App\Domains\Platform\Billing\BillingCycle;
use Illuminate\Console\Command;

final class RunBillingCycle extends Command
{
    protected $signature = 'platform:billing-cycle';

    protected $description = 'Rotina diária da mensalidade: vencidas, suspensões, cancelamentos e próximas faturas';

    public function handle(BillingCycle $cycle): int
    {
        $t = $cycle->run();

        $this->components->info(sprintf(
            '%d vencidas, %d suspensas, %d canceladas, %d faturas geradas, %d cadastros abandonados, %d lembretes, %d erros.',
            $t['overdue'],
            $t['suspended'],
            $t['canceled'],
            $t['invoiced'],
            $t['abandoned'],
            $t['reminded'],
            $t['errors'],
        ));

        return $t['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
