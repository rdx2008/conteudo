<?php

namespace App\Domains\Directory;

use App\Domains\Platform\Audit;
use App\Domains\Site\PublicMedia;
use App\Enums\ListingStatus;
use App\Models\City;
use App\Models\DirectoryListing;
use App\Models\Neighborhood;
use App\Models\Tenant;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Anúncio da profissional no diretório da rede (escopo P9).
 *
 * Regras do legado preservadas: anúncio ocultado pela suspensão volta
 * sozinho na reativação; o despublicado pela profissional não volta.
 */
final class DirectoryListings
{
    public function __construct(private readonly PublicMedia $media) {}

    /** Anúncio da profissional, criado como rascunho na primeira visita. */
    public function forTenant(Tenant $tenant): DirectoryListing
    {
        return DirectoryListing::query()->firstOrCreate(
            [],
            ['title' => $tenant->name, 'slug' => $this->uniqueSlug($tenant->name)],
        );
    }

    /**
     * @param  array{title: string, description?: string|null, city: string, state: string, neighborhood?: string|null, types?: list<int>}  $data
     */
    public function save(DirectoryListing $listing, array $data): void
    {
        $city = City::findOrCreateByName($data['city'], $data['state']);
        $neighborhood = isset($data['neighborhood']) && trim($data['neighborhood']) !== ''
            ? Neighborhood::findOrCreateByName($city, $data['neighborhood'])
            : null;

        $listing->fill([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'city_id' => $city->id,
            'neighborhood_id' => $neighborhood?->id,
        ]);

        if ($listing->isDirty('title') && $listing->status !== ListingStatus::Published) {
            $listing->slug = $this->uniqueSlug($data['title'], $listing->id);
        }

        $listing->save();
        $listing->types()->sync($data['types'] ?? []);
    }

    /** Publica, ou manda para análise quando a agência modera. */
    public function publish(DirectoryListing $listing): void
    {
        if ($listing->city_id === null || $listing->cover_path === null) {
            throw ValidationException::withMessages(['listing' => 'Preencha a cidade e envie a foto de capa antes de publicar.']);
        }

        $moderated = (bool) config('platform.directory_moderation');

        $listing->forceFill([
            'status' => $moderated ? ListingStatus::Pending : ListingStatus::Published,
            'published_at' => $moderated ? $listing->published_at : CarbonImmutable::now(),
            'rejection_reason' => null,
        ])->save();
    }

    public function unpublish(DirectoryListing $listing): void
    {
        $listing->forceFill(['status' => ListingStatus::Unpublished])->save();
    }

    public function approve(DirectoryListing $listing): void
    {
        $listing->forceFill([
            'status' => ListingStatus::Published,
            'published_at' => CarbonImmutable::now(),
            'rejection_reason' => null,
        ])->save();

        app(Audit::class)->record('listing.approved', $listing);
    }

    public function reject(DirectoryListing $listing, string $reason): void
    {
        $listing->forceFill(['status' => ListingStatus::Rejected, 'rejection_reason' => $reason])->save();

        app(Audit::class)->record('listing.rejected', $listing, after: ['motivo' => $reason]);
    }

    public function setCover(DirectoryListing $listing, UploadedFile $file): void
    {
        $path = $this->media->storeImage($file, 'anuncios/'.$listing->tenant_id, 1400);
        $previous = $listing->cover_path;
        $listing->forceFill(['cover_path' => $path])->save();
        $this->media->delete($previous);
    }

    public function addPhoto(DirectoryListing $listing, UploadedFile $file): void
    {
        $photos = $listing->photos ?? [];

        if (count($photos) >= DirectoryListing::MAX_PHOTOS) {
            throw ValidationException::withMessages(['file' => sprintf('Até %d fotos na galeria.', DirectoryListing::MAX_PHOTOS)]);
        }

        $photos[] = $this->media->storeImage($file, 'anuncios/'.$listing->tenant_id, 1400);
        $listing->forceFill(['photos' => $photos])->save();
    }

    public function removePhoto(DirectoryListing $listing, int $index): void
    {
        $photos = $listing->photos ?? [];

        if (isset($photos[$index])) {
            $this->media->delete($photos[$index]);
            unset($photos[$index]);
            $listing->forceFill(['photos' => array_values($photos)])->save();
        }
    }

    /** Suspensão ou cancelamento: tira do ar sem mexer na escolha dela. */
    public function autoHide(Tenant $tenant): void
    {
        DirectoryListing::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->update(['auto_hidden' => true]);
    }

    /** Reativação: volta só o que foi ocultado automaticamente. */
    public function restore(Tenant $tenant): void
    {
        DirectoryListing::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('auto_hidden', true)
            ->update(['auto_hidden' => false]);
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title), 120, '') ?: 'anuncio';
        $slug = $base;

        for ($i = 2; DirectoryListing::query()->withoutGlobalScope(TenantScope::class)
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
