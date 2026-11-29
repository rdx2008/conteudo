<?php

use App\Http\Middleware\EnsureModuleActive;
use App\Http\Middleware\EnsureTenantIsAvailable;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyTenant;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // O tenant precisa estar resolvido antes da autenticação: o
        // redirecionamento para o login usa o host da profissional.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: IdentifyTenant::class,
        );

        $middleware->alias([
            'tenant' => IdentifyTenant::class,
            'tenant.available' => EnsureTenantIsAvailable::class,
            'tenant.member' => EnsureTenantMember::class,
            'module' => EnsureModuleActive::class,
        ]);

        // O Coolify (Traefik) termina o TLS e repassa por proxy.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
