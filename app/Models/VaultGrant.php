<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acesso de um cliente a um pack: comprado ou liberado pela profissional.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $vault_item_id
 * @property string $source purchase ou manual
 * @property int|null $order_id
 * @property int|null $granted_by
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $created_at
 * @property-read Customer $customer
 * @property-read VaultItem $item
 */
class VaultGrant extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'vault_item_id', 'source', 'order_id', 'granted_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<VaultItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(VaultItem::class, 'vault_item_id');
    }
}
