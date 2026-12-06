<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AgeVerified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Resultado da selfie. A análise roda no celular e a foto nunca sai dele:
 * aqui chega só "aprovado" ou "não aprovado" e a idade estimada.
 */
final class AgeGateController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', 'in:ok,fail'],
            'age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'back' => ['nullable', 'string', 'max:2000'],
        ]);

        $back = (string) ($data['back'] ?? '/');
        $back = str_starts_with($back, '/') && ! str_starts_with($back, '//') ? $back : '/';

        if (AgeVerified::blocked($request)) {
            return redirect($back);
        }

        if ($data['result'] === 'ok' && (int) ($data['age'] ?? 0) >= AgeVerified::MIN_AGE) {
            $request->session()->forget('age_fails');

            return redirect($back)->withCookie(AgeVerified::cookie());
        }

        $fails = (int) $request->session()->get('age_fails', 0) + 1;

        if ($fails >= AgeVerified::MAX_ATTEMPTS) {
            $request->session()->forget('age_fails');

            return redirect($back)->withCookie(AgeVerified::blockCookie());
        }

        $request->session()->put('age_fails', $fails);

        return redirect($back)->with('age_retry', true);
    }
}
