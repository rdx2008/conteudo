<?php

namespace App\Http\Middleware;

use App\Domains\Monetization\CustomerAuth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Área do cliente: sem login, vai para "Entrar" e volta depois. */
final class EnsureCustomer
{
    public function __construct(private readonly CustomerAuth $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->auth->current() === null) {
            session()->put('url.intended', $request->fullUrl());

            return to_route('account.login');
        }

        return $next($request);
    }
}
