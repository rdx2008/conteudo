<?php

namespace App\Support\Tenancy;

use App\Domains\Platform\AddOns;
use App\Enums\DomainType;
use App\Models\Tenant;
use App\Models\TenantDomain;
use Illuminate\Support\Facades\Cache;

/**
 * Descobre o tenant dono de um host.
 *
 * O resultado fica em cache por alguns minutos para não consultar o banco
 * em todo request. TenantDomain limpa o cache ao ser salvo ou removido.
 */
final class TenantResolver
{
    private const TTL_SECONDS = 300;

    public function resolve(string $host): ?Tenant
    {
        $host = HostPattern::normalize($host);

        $tenantId = Cache::remember(
            self::cacheKey($host),
            self::TTL_SECONDS,
            fn (): int => $this->tenantIdFor($host),
        );

        if ($tenantId === 0) {
            return null;
        }

        return Tenant::query()->find($tenantId);
    }

    /**
     * Dono do host. Domínio próprio só vale com o add-on em vigor (ou
     * incluso no plano); sem ele o endereço da plataforma segue abrindo.
     */
    private function tenantIdFor(string $host): int
    {
        $domain = TenantDomain::query()->where('host', $host)->whereNotNull('verified_at')->first();

        if ($domain === null) {
            return 0;
        }

        if ($domain->type === DomainType::Custom) {
            $tenant = Tenant::query()->find($domain->tenant_id);

            if ($tenant === null || ! app(AddOns::class)->domainAllowed($tenant)) {
                return 0;
            }
        }

        return (int) $domain->tenant_id;
    }

    public static function forget(string $host): void
    {
        Cache::forget(self::cacheKey(HostPattern::normalize($host)));
    }

    private static function cacheKey(string $host): string
    {
        return 'tenant-host:'.$host;
    }
}
