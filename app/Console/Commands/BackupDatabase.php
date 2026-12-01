<?php

namespace App\Console\Commands;

use App\Domains\Platform\Ops\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

final class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Gera o dump do PostgreSQL e envia para o disco de backup';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $r = $backup->run();
        } catch (Throwable $e) {
            report($e);
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Backup %s (%s MB). %d antigo(s) removido(s).',
            $r['file'],
            number_format($r['bytes'] / 1048576, 1, ',', '.'),
            $r['pruned'],
        ));

        return self::SUCCESS;
    }
}
