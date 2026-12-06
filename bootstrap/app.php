<?php

use App\Domains\Payments\CheckoutException;
use App\Domains\Scheduling\SchedulingException;
use App\Http\Middleware\AgeVerified;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\EnsureModuleActive;
use App\Http\Middleware\EnsureTenantIsAvailable;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetPublicLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Cabeçalhos de segurança em tudo, inclusive no painel da agência.
        $middleware->append(SecurityHeaders::class);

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
            'customer' => EnsureCustomer::class,
            'locale' => SetPublicLocale::class,
            'age' => AgeVerified::class,
        ]);

        // Webhooks de gateway chegam sem sessão: autenticados pelo token
        // de cada integração, não por CSRF.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // O Coolify (Traefik) termina o TLS e repassa por proxy.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Regra de negócio da agenda violada: volta para a tela com a
        // mensagem, como erro de formulário. Não é falha do sistema.
        $exceptions->dontReport([SchedulingException::class, CheckoutException::class]);

        $exceptions->render(function (CheckoutException $e, Request $request) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['code' => 'checkout', 'message' => __($e->getMessage())], 422);
            }

            return back()->withInput()->withErrors(['payment' => __($e->getMessage())]);
        });

        $exceptions->render(function (SchedulingException $e, Request $request) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['code' => 'scheduling_rule', 'message' => __($e->getMessage())], 422);
            }

            return back()->withInput()->withErrors(['booking' => __($e->getMessage())]);
        });
    })->create();
