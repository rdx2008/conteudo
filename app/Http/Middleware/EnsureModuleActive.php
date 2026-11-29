<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloqueia rotas de módulos não contratados. Uso: ->middleware('module:vault').
 *
 * - API (JSON): 403 com code "module_inactive", mesmo contrato do
 *   MBP_Modules::guard() do legado.
 * - Painel (Inertia): tela de módulo bloqueado com chamada para contratar.
 */
final class EnsureModuleActive
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $required = Module::from($module);
        $tenant = $this->current->getOrFail();

        if ($tenant->hasModule($required)) {
            return $next($request);
        }

        $message = sprintf('O módulo "%s" não está ativo nesta assinatura.', $required->label());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['code' => 'module_inactive', 'message' => $message], 403);
        }

        $response = Inertia::render('Painel/ModuleLocked', [
            'module' => [
                'slug' => $required->value,
                'label' => $required->label(),
                'description' => $required->description(),
                'icon' => $required->icon(),
            ],
            'reason' => $tenant->status->allowsModules() ? 'not_contracted' : 'tenant_inactive',
            'accountUrl' => 'https://'.config('platform.hosts.platform').'/minha-conta',
        ])->toResponse($request);

        // Navegação Inertia precisa de 200 para renderizar a página em vez
        // do modal de erro. Carregamento completo responde 403.
        if (! $request->header('X-Inertia')) {
            $response->setStatusCode(403);
        }

        return $response;
    }
}
