<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Plano de destaque no diretório (preço e duração definidos pela agência).
 *
 * @property int $id
 * @property string $name
 * @property int $days
 * @property int $price_cents
 * @property bool $is_active
 * @property int $sort_order
 */
class BoostPlan extends Model
{
    protected $fillable = ['name', 'days', 'price_cents', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'price_cents' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
