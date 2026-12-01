<?php

namespace App\Console\Commands;

use App\Domains\Platform\Ops\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

final class VerifyBackup extends Command
{
    protected $signature = 'backup:verify {--restore : Restaura no banco BACKUP_VERIFY_DATABASE e conta as profissionais}';

    protected $description = 'Baixa o último backup e confere se ele é restaurável';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $r = $backup->verify((bool) $this->option('restore'));
        } catch (Throwable $e) {
            report($e);
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Arquivo', $r['file']);
        $this->components->twoColumnDetail('Tamanho', number_format($r['bytes'] / 1048576, 1, ',', '.').' MB');
        $this->components->twoColumnDetail('Tabelas com dados', (string) $r['tables']);

        if ($r['restored']) {
            $this->components->twoColumnDetail('Restaurado', $r['tenants'].' profissional(is) no banco de teste');
        }

        if ($r['missing'] !== []) {
            $this->components->error('Tabelas ausentes no dump: '.implode(', ', $r['missing']));

            return self::FAILURE;
        }

        $this->components->info('Backup válido.');

        return self::SUCCESS;
    }
}
