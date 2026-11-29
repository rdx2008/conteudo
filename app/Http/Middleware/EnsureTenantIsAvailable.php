<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site público fora do ar quando a profissional está suspensa, cancelada
 * ou ainda não pagou a primeira mensalidade.
 */
final class EnsureTenantIsAvailable
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->current->getOrFail();

        if (! $tenant->status->isPubliclyAvailable()) {
            return response()->view('tenant.unavailable', ['tenant' => $tenant], 503);
        }

        return $next($request);
    }
}
