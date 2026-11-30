<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Platform\Impersonation;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Entrada e saída do modo "entrar como" no endereço da profissional.
 */
final class ImpersonationController extends Controller
{
    public function enter(Request $request, string $nonce, Impersonation $impersonation, CurrentTenant $current): RedirectResponse
    {
        $data = $impersonation->consume($nonce);
        $tenant = $current->getOrFail();

        abort_if($data === null || $data['tenant_id'] !== $tenant->id, 403, 'Link de acesso expirado ou já usado.');

        $user = User::query()->findOrFail($data['user_id']);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(Impersonation::SESSION_KEY, $data['admin']);

        return redirect('/painel');
    }

    public function leave(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);

        return redirect()->away($scheme.'://'.config('platform.hosts.admin').($port ? ':'.$port : '').'/');
    }
}
