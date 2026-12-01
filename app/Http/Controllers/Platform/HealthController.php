<?php

namespace App\Http\Controllers\Platform;

use App\Domains\Platform\Ops\Health;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /ops/saude para o monitor externo (Uptime Kuma, Coolify). Responde
 * 503 quando algo falha, para o monitor alertar. Sem token configurado a
 * rota não existe (404); com token errado, 404 também, sem dar pista.
 */
final class HealthController extends Controller
{
    public function __invoke(Request $request, Health $health): JsonResponse
    {
        $token = (string) config('platform.ops.health_token');

        if ($token === '' || ! hash_equals($token, (string) $request->bearerToken())) {
            abort(404);
        }

        $checks = $health->checks();
        $ok = Health::allOk($checks);

        return response()->json(['ok' => $ok, 'checks' => $checks], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
