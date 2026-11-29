<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Plano VIP (escopo T10): período de acesso, packs VIP e créditos incluídos.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $description
 * @property int $price_cents
 * @property int $period_days
 * @property bool $vault_access
 * @property int $credits
 * @property int $credit_validity_days 0 = vale até o fim do período
 * @property list<int>|null $service_ids
 * @property bool $is_active
 */
class VipPlan extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'vault_access' => true,
        'credits' => 0,
        'credit_validity_days' => 0,
        'is_active' => true,
    ];

    protected $fillable = ['name', 'description', 'price_cents', 'period_days', 'vault_access', 'credits', 'credit_validity_days', 'service_ids', 'is_active'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'period_days' => 'integer',
            'vault_access' => 'boolean',
            'credits' => 'integer',
            'credit_validity_days' => 'integer',
            'service_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<VipPlan>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
