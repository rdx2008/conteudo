<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\HostPattern;
use App\Support\Tenancy\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve o tenant pelo host e o coloca no contexto.
 *
 * Host desconhecido ou domínio próprio ainda não verificado responde 404.
 */
final class IdentifyTenant
{
    public function __construct(
        private readonly TenantResolver $resolver,
        private readonly CurrentTenant $current,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->resolver->resolve($request->getHost());

        abort_if($tenant === null, 404);

        $this->current->set($tenant);

        // O host faz parte do padrão de domínio das rotas de tenant.
        // Fica como padrão na geração de URLs e sai dos parâmetros que
        // chegariam aos controllers.
        URL::defaults([HostPattern::PARAMETER => $request->getHost()]);
        $request->route()?->forgetParameter(HostPattern::PARAMETER);

        View::share('tenant', $tenant);

        return $next($request);
    }
}
