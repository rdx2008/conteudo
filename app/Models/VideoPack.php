<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Pacote de minutos de vídeo chamada (escopo T12).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property int $minutes
 * @property int $price_cents
 * @property int $validity_days 0 = sem validade
 * @property bool $is_active
 */
class VideoPack extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'validity_days' => 0,
        'is_active' => true,
    ];

    protected $fillable = ['name', 'minutes', 'price_cents', 'validity_days', 'is_active'];

    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'price_cents' => 'integer',
            'validity_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<VideoPack>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
