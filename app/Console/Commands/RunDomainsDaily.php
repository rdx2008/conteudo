<?php

namespace App\Console\Commands;

use App\Domains\Domains\CustomDomains;
use App\Domains\Domains\TraefikRoutes;
use Illuminate\Console\Command;

/**
 * Rotina diária dos domínios próprios (escopo P8): tenta verificar quem
 * aguarda DNS, consulta o vencimento de quem passou de 11 meses e
 * regrava as rotas do Traefik (cobre um arquivo apagado à mão).
 */
final class RunDomainsDaily extends Command
{
    protected $signature = 'domains:daily';

    protected $description = 'Verifica DNS pendente, consulta vencimento e regrava as rotas do Traefik';

    public function handle(CustomDomains $domains, TraefikRoutes $traefik): int
    {
        $result = $domains->daily();
        $traefik->sync();

        $this->components->info(sprintf('%d domínios verificados, %d vencendo.', $result['verified'], $result['expiring']));

        return self::SUCCESS;
    }
}
