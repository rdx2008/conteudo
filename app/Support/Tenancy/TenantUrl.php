<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;

/**
 * Links assinados no domínio da profissional, gerados de qualquer lugar
 * (request do site, webhook no host da plataforma, fila). A assinatura
 * cobre só caminho e query: as rotas usam o middleware "signed:relative".
 */
final class TenantUrl
{
    /** @param  array<string, mixed>  $parameters */
    public static function signed(Tenant $tenant, string $route, array $parameters, CarbonInterface $expiresAt): string
    {
        $base = rtrim($tenant->url('/'), '/');
        $host = (string) parse_url($base, PHP_URL_HOST);

        $path = URL::temporarySignedRoute(
            $route,
            $expiresAt,
            [...$parameters, HostPattern::PARAMETER => $host],
            absolute: false,
        );

        return $base.$path;
    }
}
