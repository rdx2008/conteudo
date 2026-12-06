<?php

namespace App\Models;

use App\Enums\ListingStatus;
use App\Enums\Module;
use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Anúncio da profissional no diretório da rede (escopo P9). Um por tenant.
 *
 * O portal lista anúncios de todos os tenants: as consultas públicas usam
 * scopeVisible(), que remove o TenantScope de forma explícita.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $title
 * @property string $slug
 * @property int|null $city_id
 * @property int|null $neighborhood_id
 * @property string|null $description
 * @property string|null $cover_path
 * @property list<string>|null $photos
 * @property bool $show_on_map aparece na busca pelo mapa (só no centro do bairro)
 * @property ListingStatus $status
 * @property bool $auto_hidden
 * @property string|null $rejection_reason
 * @property int $views
 * @property int $booking_clicks
 * @property Carbon|null $published_at
 * @property string|null $tagline
 * @property list<array{label: string, cents: int}>|null $prices
 * @property int|null $price_from_cents
 * @property list<array{label: string, value: string}>|null $specs
 * @property list<string>|null $service_locations
 * @property list<string>|null $payment_methods
 * @property list<string>|null $videos
 * @property Carbon|null $verified_at
 * @property Carbon|null $available_until
 * @property string $rating_avg
 * @property int $rating_count
 * @property int $whatsapp_clicks
 * @property Carbon|null $boosted_until
 * @property-read City|null $city
 * @property-read Neighborhood|null $neighborhood
 * @property-read Tenant $tenant
 */
class DirectoryListing extends Model
{
    use BelongsToTenant;

    public const MAX_PHOTOS = 12;

    public const PER_PAGE = 24;

    public const MAX_VIDEOS = 2;

    public const MAX_PRICES = 6;

    public const MAX_SPECS = 9;

    /** Onde atende (filtro e perfil). */
    public const LOCATIONS = [
        'espaco' => 'Espaço próprio',
        'hotel' => 'Hotel',
        'domicilio' => 'Domicílio',
        'empresa' => 'Empresas e eventos',
    ];

    public const PAYMENTS = [
        'pix' => 'Pix',
        'dinheiro' => 'Dinheiro',
        'cartao' => 'Cartão',
    ];

    /** Faixas do filtro de valor, em centavos: [mínimo, máximo]. */
    public const PRICE_RANGES = [
        'ate-150' => ['Até R$ 150', 0, 15000],
        '150-250' => ['R$ 150 a R$ 250', 15001, 25000],
        'acima-250' => ['Acima de R$ 250', 25001, null],
    ];

    /** "Disponível agora" vale por estas horas, ou até ela encerrar. */
    public const AVAILABLE_HOURS = 4;

    protected $fillable = [
        'title', 'slug', 'city_id', 'neighborhood_id', 'description', 'cover_path', 'photos',
        'status', 'auto_hidden', 'rejection_reason', 'published_at',
        'tagline', 'prices', 'price_from_cents', 'specs', 'service_locations', 'payment_methods', 'videos',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
        'auto_hidden' => false,
        'views' => 0,
        'booking_clicks' => 0,
        'whatsapp_clicks' => 0,
        'rating_avg' => 0,
        'rating_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => ListingStatus::class,
            'auto_hidden' => 'boolean',
            'photos' => 'array',
            'views' => 'integer',
            'booking_clicks' => 'integer',
            'published_at' => 'datetime',
            'prices' => 'array',
            'price_from_cents' => 'integer',
            'specs' => 'array',
            'service_locations' => 'array',
            'payment_methods' => 'array',
            'videos' => 'array',
            'verified_at' => 'datetime',
            'available_until' => 'datetime',
            'show_on_map' => 'boolean',
            'boosted_until' => 'datetime',
            'rating_count' => 'integer',
            'whatsapp_clicks' => 'integer',
        ];
    }

    /**
     * Anúncios que o portal mostra: publicados, não ocultados pela
     * suspensão e de quem ainda tem o módulo.
     *
     * @param  Builder<DirectoryListing>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->withoutGlobalScope(TenantScope::class)
            ->where('status', ListingStatus::Published)
            ->where('auto_hidden', false)
            ->whereHas('tenant.moduleRows', fn (Builder $q) => $q->where('module', Module::Directory->value));
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return BelongsTo<Neighborhood, $this> */
    public function neighborhood(): BelongsTo
    {
        return $this->belongsTo(Neighborhood::class);
    }

    /** @return BelongsToMany<MassageType, $this> */
    public function types(): BelongsToMany
    {
        return $this->belongsToMany(MassageType::class, 'directory_listing_types');
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path !== null ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** @return list<string> */
    public function photoUrls(): array
    {
        return array_map(fn (string $path): string => Storage::disk('public')->url($path), $this->photos ?? []);
    }

    /** @return HasMany<DirectoryReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(DirectoryReview::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return list<string> */
    public function videoUrls(): array
    {
        return array_map(fn (string $path): string => Storage::disk('public')->url($path), $this->videos ?? []);
    }

    /**
     * Capa e galeria juntas, na ordem do mosaico do perfil.
     *
     * @return list<string>
     */
    public function allPhotoUrls(): array
    {
        return array_values(array_filter([$this->coverUrl(), ...$this->photoUrls()]));
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function isAvailableNow(): bool
    {
        return $this->available_until !== null && $this->available_until->isFuture();
    }

    public function isBoosted(): bool
    {
        return $this->boosted_until !== null && $this->boosted_until->isFuture();
    }

    public function rating(): float
    {
        return round((float) $this->rating_avg, 1);
    }

    public static function money(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', '.');
    }

    public function location(): string
    {
        return collect([$this->neighborhood?->name, $this->city?->label()])->filter()->implode(' · ');
    }
}
