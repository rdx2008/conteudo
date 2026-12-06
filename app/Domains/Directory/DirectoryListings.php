<?php

namespace App\Domains\Directory;

use App\Domains\Platform\Audit;
use App\Domains\Site\PublicMedia;
use App\Enums\BookingStatus;
use App\Enums\ListingStatus;
use App\Jobs\GeocodePlace;
use App\Jobs\NotifyListingAvailable;
use App\Models\Booking;
use App\Models\City;
use App\Models\DirectoryListing;
use App\Models\Neighborhood;
use App\Models\Service;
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

    /** Endereço público do diretório (com a porta do ambiente local). */
    public static function baseUrl(): string
    {
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);

        return (app()->isProduction() ? 'https' : request()->getScheme()).'://'.config('platform.hosts.directory')
            .(is_int($port) && ! in_array($port, [80, 443], true) ? ':'.$port : '');
    }

    /**
     * Link para a cliente avaliar o atendimento no diretório, quando a
     * profissional tem anúncio no ar e o atendimento pode ser avaliado.
     */
    public function reviewUrl(Booking $booking): ?string
    {
        if ($booking->status !== BookingStatus::Completed) {
            return null;
        }

        $listing = DirectoryListing::query()->visible()->where('tenant_id', $booking->tenant_id)->first();

        if ($listing === null || app(DirectoryReviews::class)->reviewableBooking($listing, $booking->manage_token) === null) {
            return null;
        }

        return self::baseUrl().'/anuncio/'.$listing->slug.'/avaliar/'.$booking->manage_token;
    }

    /** Anúncio da profissional, criado como rascunho na primeira visita. */
    public function forTenant(Tenant $tenant): DirectoryListing
    {
        return DirectoryListing::query()->firstOrCreate(
            [],
            ['title' => $tenant->name, 'slug' => $this->uniqueSlug($tenant->name)],
        );
    }

    /**
     * @param  array{title: string, description?: string|null, city: string, state: string, neighborhood?: string|null, types?: list<int>, tagline?: string|null, prices?: list<array{label: string, cents: int}>, specs?: list<array{label: string, value: string}>, service_locations?: list<string>, payment_methods?: list<string>}  $data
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
            'tagline' => isset($data['tagline']) && trim($data['tagline']) !== '' ? trim($data['tagline']) : null,
            'prices' => ($data['prices'] ?? []) !== [] ? $data['prices'] : null,
            'specs' => ($data['specs'] ?? []) !== [] ? $data['specs'] : null,
            'service_locations' => $this->only($data['service_locations'] ?? [], DirectoryListing::LOCATIONS),
            'payment_methods' => $this->only($data['payment_methods'] ?? [], DirectoryListing::PAYMENTS),
        ]);
        $listing->price_from_cents = $this->priceFrom($listing);

        if ($listing->isDirty('title') && $listing->status !== ListingStatus::Published) {
            $listing->slug = $this->uniqueSlug($data['title'], $listing->id);
        }

        if ($listing->isDirty(['title', 'description', 'tagline', 'prices', 'specs'])) {
            $this->backToReview($listing);
        }

        $listing->save();
        $listing->types()->sync($data['types'] ?? []);

        // Bairro novo: busca o centro dele para o mapa, em segundo plano.
        if ($neighborhood !== null && $neighborhood->lat === null && $neighborhood->geocoded_at === null) {
            GeocodePlace::dispatch($neighborhood->id);
        }
    }

    /**
     * Com moderação ligada, texto ou mídia nova em anúncio já aprovado volta
     * para análise: a aprovação vale para o que a agência viu.
     */
    private function backToReview(DirectoryListing $listing): void
    {
        if ((bool) config('platform.directory_moderation') && $listing->status === ListingStatus::Published) {
            $listing->status = ListingStatus::Pending;
        }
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

    public function setVerified(DirectoryListing $listing, bool $verified): void
    {
        $listing->forceFill(['verified_at' => $verified ? CarbonImmutable::now() : null])->save();
        app(Audit::class)->record($verified ? 'listing.verified' : 'listing.unverified', $listing);
    }

    public function setCover(DirectoryListing $listing, UploadedFile $file): void
    {
        $path = $this->media->storeImage($file, 'anuncios/'.$listing->tenant_id, 1400);
        $previous = $listing->cover_path;
        $listing->forceFill(['cover_path' => $path]);
        $this->backToReview($listing);
        $listing->save();
        $this->media->delete($previous);
    }

    public function addPhoto(DirectoryListing $listing, UploadedFile $file): void
    {
        $photos = $listing->photos ?? [];

        if (count($photos) >= DirectoryListing::MAX_PHOTOS) {
            throw ValidationException::withMessages(['file' => sprintf('Até %d fotos na galeria.', DirectoryListing::MAX_PHOTOS)]);
        }

        $photos[] = $this->media->storeImage($file, 'anuncios/'.$listing->tenant_id, 1400);
        $listing->forceFill(['photos' => $photos]);
        $this->backToReview($listing);
        $listing->save();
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

    public function addVideo(DirectoryListing $listing, UploadedFile $file): void
    {
        $videos = $listing->videos ?? [];

        if (count($videos) >= DirectoryListing::MAX_VIDEOS) {
            throw ValidationException::withMessages(['file' => sprintf('Até %d vídeos no anúncio.', DirectoryListing::MAX_VIDEOS)]);
        }

        $videos[] = $this->media->storeVideo($file, 'anuncios/'.$listing->tenant_id);
        $listing->forceFill(['videos' => $videos]);
        $this->backToReview($listing);
        $listing->save();
    }

    public function removeVideo(DirectoryListing $listing, int $index): void
    {
        $videos = $listing->videos ?? [];

        if (isset($videos[$index])) {
            $this->media->delete($videos[$index]);
            unset($videos[$index]);
            $listing->forceFill(['videos' => $videos === [] ? null : array_values($videos)])->save();
        }
    }

    /** Aparecer (ou não) na busca pelo mapa. Só o centro do bairro aparece. */
    public function setShowOnMap(DirectoryListing $listing, bool $show): void
    {
        $listing->forceFill(['show_on_map' => $show])->save();
        $listing->loadMissing('neighborhood');

        if ($show && $listing->neighborhood !== null && $listing->neighborhood->lat === null) {
            GeocodePlace::dispatch($listing->neighborhood->id);
        }
    }

    /** "Disponível agora": liga por algumas horas ou desliga. */
    public function setAvailable(DirectoryListing $listing, bool $available): void
    {
        $listing->forceFill([
            'available_until' => $available ? CarbonImmutable::now()->addHours(DirectoryListing::AVAILABLE_HOURS) : null,
        ])->save();

        if ($available) {
            NotifyListingAvailable::dispatch($listing->id)->afterCommit();
        }
    }

    /**
     * Recalcula o "a partir de" quando a profissional muda os serviços,
     * para o filtro de valor não ficar desatualizado.
     */
    public function refreshPrice(int $tenantId): void
    {
        $listing = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenantId)->first();

        if ($listing !== null) {
            $listing->forceFill(['price_from_cents' => $this->priceFrom($listing)])->saveQuietly();
        }
    }

    /**
     * Valores do perfil: a tabela do anúncio ou, sem ela, os serviços
     * ativos da agenda.
     *
     * @return list<array{label: string, cents: int}>
     */
    public function priceTable(DirectoryListing $listing): array
    {
        if (($listing->prices ?? []) !== []) {
            return $listing->prices ?? [];
        }

        return array_values(Service::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $listing->tenant_id)
            ->where('is_active', true)
            ->orderBy('price_cents')
            ->limit(DirectoryListing::MAX_PRICES)
            ->get()
            ->map(fn (Service $s): array => [
                // O nome às vezes já traz a duração ("Relaxante 30 min").
                'label' => str_contains(mb_strtolower($s->name), 'min') ? $s->name : $s->name.' · '.$s->duration_minutes.' min',
                'cents' => $s->price_cents,
            ])
            ->all());
    }

    private function priceFrom(DirectoryListing $listing): ?int
    {
        $cents = array_filter(array_column($this->priceTable($listing), 'cents'), fn (int $c): bool => $c > 0);

        return $cents === [] ? null : min($cents);
    }

    /**
     * @param  list<string>  $values
     * @param  array<string, string>  $allowed
     * @return list<string>|null
     */
    private function only(array $values, array $allowed): ?array
    {
        $kept = array_values(array_intersect(array_keys($allowed), $values));

        return $kept === [] ? null : $kept;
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
