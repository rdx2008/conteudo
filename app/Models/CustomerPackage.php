<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pacote comprado (ou concedido) por um cliente. O saldo em si fica no
 * lote da carteira (wallet_lot_id); aqui é o registro da venda.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $package_id
 * @property int|null $order_id
 * @property int|null $wallet_lot_id
 * @property int $credits
 * @property CarbonInterface|null $expires_at
 * @property int|null $granted_by
 * @property CarbonInterface|null $created_at
 * @property-read Package $package
 * @property-read Customer $customer
 */
class CustomerPackage extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'package_id', 'order_id', 'wallet_lot_id', 'credits', 'expires_at', 'granted_by'];

    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
