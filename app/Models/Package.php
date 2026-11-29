<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pacote de créditos à venda (escopo T8). 1 crédito = 60 minutos.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $description
 * @property int $credits
 * @property int $price_cents
 * @property int $validity_days 0 = sem validade
 * @property list<int>|null $service_ids null = todos os serviços
 * @property bool $is_active
 */
class Package extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'validity_days' => 0,
        'is_active' => true,
    ];

    protected $fillable = ['name', 'description', 'credits', 'price_cents', 'validity_days', 'service_ids', 'is_active'];

    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'price_cents' => 'integer',
            'validity_days' => 'integer',
            'service_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<Package>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return HasMany<CustomerPackage, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(CustomerPackage::class);
    }

    public function minutes(): int
    {
        return $this->credits * 60;
    }
}
