<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O /painel só abre para quem é membro do tenant do host atual.
 *
 * Impede que uma profissional logada no próprio site abra o painel de
 * outra trocando o host.
 */
final class EnsureTenantMember
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && $this->current->getOrFail()->isMember($user),
            403,
            'Você não tem acesso a este painel.',
        );

        return $next($request);
    }
}
