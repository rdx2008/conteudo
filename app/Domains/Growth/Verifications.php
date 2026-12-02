<?php

namespace App\Domains\Growth;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Platform\Audit;
use App\Models\DirectoryListing;
use App\Models\ListingVerification;
use App\Support\Tenancy\TenantScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Verificação do perfil: a profissional envia um documento com foto e uma
 * selfie segurando o documento; a agência confere e dá o selo de verificada.
 *
 * Privacidade: os arquivos ficam num disco privado, só o super admin os
 * vê (por link assinado de poucos minutos) e são apagados assim que a
 * agência decide. Fica só o resultado.
 */
final class Verifications
{
    public function __construct(private readonly DirectoryListings $listings) {}

    public function latest(DirectoryListing $listing): ?ListingVerification
    {
        return ListingVerification::query()->withoutGlobalScope(TenantScope::class)
            ->where('directory_listing_id', $listing->id)
            ->latest('id')
            ->first();
    }

    public function submit(DirectoryListing $listing, UploadedFile $document, UploadedFile $selfie): ListingVerification
    {
        if ($listing->isVerified()) {
            throw ValidationException::withMessages(['verification' => 'Seu perfil já está verificado.']);
        }

        if ($this->latest($listing)?->status === ListingVerification::PENDING) {
            throw ValidationException::withMessages(['verification' => 'Você já tem um pedido em análise.']);
        }

        $dir = 'verificacoes/'.$listing->tenant_id;
        $disk = Storage::disk(ListingVerification::DISK);

        $verification = new ListingVerification([
            'directory_listing_id' => $listing->id,
            'document_path' => $disk->putFile($dir, $document),
            'selfie_path' => $disk->putFile($dir, $selfie),
        ]);
        $verification->tenant_id = $listing->tenant_id;
        $verification->save();

        app(Audit::class)->record('verification.requested', $listing);

        return $verification;
    }

    public function approve(ListingVerification $verification): void
    {
        $this->decide($verification, ListingVerification::APPROVED, null);
        $this->listings->setVerified($verification->listing, true);
    }

    public function reject(ListingVerification $verification, string $reason): void
    {
        $this->decide($verification, ListingVerification::REJECTED, $reason);
        app(Audit::class)->record('verification.rejected', $verification->listing, after: ['motivo' => $reason]);
    }

    /** Arquivo do pedido (documento ou selfie) para o super admin conferir. */
    public function file(ListingVerification $verification, string $kind): StreamedResponse
    {
        $path = $kind === 'selfie' ? $verification->selfie_path : $verification->document_path;
        abort_if($path === null || ! Storage::disk(ListingVerification::DISK)->exists($path), 404);

        return Storage::disk(ListingVerification::DISK)->response($path, null, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** Apaga os arquivos de verificação de uma profissional (retenção e LGPD). */
    public function purge(int $tenantId): void
    {
        Storage::disk(ListingVerification::DISK)->deleteDirectory('verificacoes/'.$tenantId);

        ListingVerification::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->update(['document_path' => null, 'selfie_path' => null]);
    }

    private function decide(ListingVerification $verification, string $status, ?string $reason): void
    {
        if ($verification->status !== ListingVerification::PENDING) {
            throw ValidationException::withMessages(['verification' => 'Este pedido já foi decidido.']);
        }

        // Decidiu: os documentos não precisam mais existir.
        $disk = Storage::disk(ListingVerification::DISK);
        $disk->delete(array_filter([$verification->document_path, $verification->selfie_path]));

        $verification->forceFill([
            'status' => $status,
            'rejection_reason' => $reason,
            'reviewed_at' => now(),
            'document_path' => null,
            'selfie_path' => null,
        ])->save();
    }
}
