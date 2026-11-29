<?php

namespace App\Http\Controllers\Webhooks;

use App\Domains\Payments\AsaasWebhookHandler;
use App\Domains\Payments\TenantPayments;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /webhooks/asaas/tenant/{tenant} no host da plataforma.
 * Sem sessão nem CSRF; autenticado pelo token exclusivo que a plataforma
 * registrou no webhook da conta da profissional (header asaas-access-token).
 */
final class AsaasTenantWebhookController extends Controller
{
    public function __invoke(Request $request, int $tenant, CurrentTenant $current, AsaasWebhookHandler $handler): JsonResponse
    {
        $model = Tenant::query()->find($tenant);

        if ($model === null) {
            return response()->json(['ok' => false], 404);
        }

        return $current->run($model, function (Tenant $model) use ($request, $handler): JsonResponse {
            $expected = app(TenantPayments::class)->settings()->webhook_token;
            $given = (string) $request->header('asaas-access-token', '');

            if ($expected === null || $given === '' || ! hash_equals($expected, $given)) {
                return response()->json(['ok' => false], 401);
            }

            $payload = $request->json()->all();
            $handler->handle($model, $payload);

            return response()->json(['ok' => true]);
        });
    }
}
