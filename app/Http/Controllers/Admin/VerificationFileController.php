<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Growth\Verifications;
use App\Http\Controllers\Controller;
use App\Models\ListingVerification;
use App\Support\Tenancy\TenantScope;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega o documento ou a selfie de um pedido de verificação. Exige link
 * assinado (curta duração) e um super admin logado; nada é público.
 */
final class VerificationFileController extends Controller
{
    public function __invoke(int $verification, string $kind, Verifications $verifications): StreamedResponse
    {
        abort_unless(auth()->user()?->is_super_admin === true, 403);

        $record = ListingVerification::query()->withoutGlobalScope(TenantScope::class)->findOrFail($verification);

        return $verifications->file($record, $kind === 'selfie' ? 'selfie' : 'document');
    }
}
