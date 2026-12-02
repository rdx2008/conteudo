<?php

namespace App\Domains\Domains;

use App\Domains\Platform\AddOns;
use App\Enums\DomainType;
use App\Models\Tenant;
use App\Models\TenantDomain;
use Illuminate\Support\Facades\Log;

/**
 * Grava a configuração dinâmica do Traefik com um roteador por domínio
 * próprio verificado (escopo seção 3). O Traefik do Coolify lê a pasta
 * sem reiniciar e emite o certificado Let's Encrypt de cada domínio.
 *
 * Sem TRAEFIK_DYNAMIC_DIR, não faz nada: o domínio funciona se alguém
 * cadastrar o host no Coolify à mão.
 */
class TraefikRoutes
{
    public const FILE = 'mbp-custom-domains.yaml';

    public function sync(): void
    {
        $dir = config('platform.custom_domains.traefik_dir');

        if (! is_string($dir) || $dir === '') {
            return;
        }

        if (! is_dir($dir) || ! is_writable($dir)) {
            Log::warning('Pasta do Traefik indisponível para domínios próprios.', ['dir' => $dir]);

            return;
        }

        $tmp = $dir.'/.'.self::FILE.'.tmp';
        file_put_contents($tmp, $this->yaml());
        // rename é atômico: o Traefik nunca lê um arquivo pela metade.
        rename($tmp, $dir.'/'.self::FILE);
    }

    public function yaml(): string
    {
        $addons = app(AddOns::class);
        $tenants = [];

        $hosts = TenantDomain::query()
            ->where('type', DomainType::Custom)
            ->whereNotNull('verified_at')
            ->orderBy('host')
            ->get()
            // Sem add-on em vigor, sem rota nem certificado.
            ->filter(function (TenantDomain $d) use ($addons, &$tenants): bool {
                $tenants[$d->tenant_id] ??= Tenant::query()->find($d->tenant_id);

                return $tenants[$d->tenant_id] !== null && $addons->domainAllowed($tenants[$d->tenant_id]);
            })
            ->pluck('host')
            ->values()
            ->all();

        $service = (string) config('platform.custom_domains.traefik_service');
        $resolver = (string) config('platform.custom_domains.traefik_resolver');

        if ($hosts === []) {
            return "# Gerado pela plataforma. Nenhum domínio próprio ativo.\nhttp: {}\n";
        }

        $lines = ['# Gerado pela plataforma. Não edite: o arquivo é reescrito a cada mudança.', 'http:', '  routers:'];

        foreach ($hosts as $host) {
            $name = 'mbp-'.preg_replace('/[^a-z0-9]+/', '-', $host);
            $rule = 'Host(`'.$host.'`)';

            $lines[] = '    '.$name.':';
            $lines[] = '      rule: "'.$rule.'"';
            $lines[] = '      entryPoints: [https]';
            $lines[] = '      service: '.$service;
            $lines[] = '      tls:';
            $lines[] = '        certResolver: '.$resolver;
            $lines[] = '    '.$name.'-http:';
            $lines[] = '      rule: "'.$rule.'"';
            $lines[] = '      entryPoints: [http]';
            $lines[] = '      middlewares: [mbp-https]';
            $lines[] = '      service: '.$service;
        }

        $lines[] = '  middlewares:';
        $lines[] = '    mbp-https:';
        $lines[] = '      redirectScheme:';
        $lines[] = '        scheme: https';

        return implode("\n", $lines)."\n";
    }
}
