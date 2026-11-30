<?php

namespace App\Console\Commands;

use App\Domains\Privacy\TenantRetention;
use Illuminate\Console\Command;

/**
 * Retenção LGPD: anonimiza as clientes e apaga as mídias das
 * profissionais canceladas há mais de 90 dias.
 */
final class RunPrivacyRetention extends Command
{
    protected $signature = 'privacy:retention';

    protected $description = 'Anonimiza os dados das profissionais canceladas há mais de 90 dias';

    public function handle(TenantRetention $retention): int
    {
        $count = $retention->run();

        $this->components->info(sprintf('%d profissional(is) anonimizada(s).', $count));

        return self::SUCCESS;
    }
}
