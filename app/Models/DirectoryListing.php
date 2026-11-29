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
 * @property ListingStatus $status
 * @property bool $auto_hidden
 * @property string|null $rejection_reason
 * @property int $views
 * @property int $booking_clicks
 * @property Carbon|null $published_at
 * @property-read City|null $city
 * @property-read Neighborhood|null $neighborhood
 * @property-read Tenant $tenant
 */
class DirectoryListing extends Model
{
    use BelongsToTenant;

    public const MAX_PHOTOS = 6;

    public const PER_PAGE = 12;

    protected $fillable = [
        'title', 'slug', 'city_id', 'neighborhood_id', 'description', 'cover_path', 'photos',
        'status', 'auto_hidden', 'rejection_reason', 'published_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
        'auto_hidden' => false,
        'views' => 0,
        'booking_clicks' => 0,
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

    public function location(): string
    {
        return collect([$this->neighborhood?->name, $this->city?->label()])->filter()->implode(' · ');
    }
}
