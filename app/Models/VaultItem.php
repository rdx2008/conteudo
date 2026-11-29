<?php

namespace App\Models;

use App\Enums\VaultAccessTier;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pack +18 (escopo T11).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $title
 * @property string|null $description
 * @property VaultAccessTier $access_tier
 * @property int $price_cents
 * @property bool $watermark
 * @property bool $is_pinned
 * @property bool $is_published
 * @property string|null $preview_media_id
 * @property int $views
 * @property int $favorites_count
 * @property CarbonInterface|null $created_at
 * @property-read VaultMedia|null $preview
 * @property-read Collection<int, VaultMedia> $media
 */
class VaultItem extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'access_tier' => 'purchase',
        'price_cents' => 0,
        'watermark' => true,
        'is_pinned' => false,
        'is_published' => false,
        'views' => 0,
        'favorites_count' => 0,
    ];

    protected $fillable = ['title', 'description', 'access_tier', 'price_cents', 'watermark', 'is_pinned', 'is_published', 'preview_media_id'];

    protected function casts(): array
    {
        return [
            'access_tier' => VaultAccessTier::class,
            'price_cents' => 'integer',
            'watermark' => 'boolean',
            'is_pinned' => 'boolean',
            'is_published' => 'boolean',
            'views' => 'integer',
            'favorites_count' => 'integer',
        ];
    }

    /** @return HasMany<VaultMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(VaultMedia::class)->orderBy('position')->orderBy('created_at');
    }

    /** @return HasMany<VaultGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(VaultGrant::class);
    }

    /** @return BelongsTo<VaultMedia, $this> */
    public function preview(): BelongsTo
    {
        return $this->belongsTo(VaultMedia::class, 'preview_media_id');
    }

    /** @param  Builder<VaultItem>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }
}
