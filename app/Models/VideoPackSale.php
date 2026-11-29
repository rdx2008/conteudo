<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $video_pack_id
 * @property int|null $order_id
 * @property int|null $wallet_lot_id
 * @property int $minutes
 * @property CarbonInterface|null $expires_at
 * @property int|null $granted_by
 * @property CarbonInterface|null $created_at
 * @property-read VideoPack $pack
 * @property-read Customer $customer
 */
class VideoPackSale extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'video_pack_id', 'order_id', 'wallet_lot_id', 'minutes', 'expires_at', 'granted_by'];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<VideoPack, $this> */
    public function pack(): BelongsTo
    {
        return $this->belongsTo(VideoPack::class, 'video_pack_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
