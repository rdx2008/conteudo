<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Item do pedido. Sem tenant_id próprio: só é lido pelo pedido, que já é
 * isolado por tenant.
 *
 * @property int $id
 * @property int $order_id
 * @property string $purchasable_type
 * @property int $purchasable_id
 * @property string $description
 * @property int $quantity
 * @property int $amount_cents
 * @property array<string, mixed>|null $meta
 */
class OrderItem extends Model
{
    protected $fillable = ['purchasable_type', 'purchasable_id', 'description', 'quantity', 'amount_cents', 'meta'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'amount_cents' => 'integer',
            'meta' => 'array',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return MorphTo<Model, $this> */
    public function purchasable(): MorphTo
    {
        return $this->morphTo();
    }
}
