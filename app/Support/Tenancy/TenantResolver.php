<?php

namespace App\Support\Tenancy;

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
            fn (): int => (int) TenantDomain::query()
                ->where('host', $host)
                ->whereNotNull('verified_at')
                ->value('tenant_id'),
        );

        if ($tenantId === 0) {
            return null;
        }

        return Tenant::query()->find($tenantId);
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
