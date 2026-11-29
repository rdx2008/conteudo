<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uso de cupom por uma profissional. Escrito só pela camada de plataforma.
 *
 * @property int $id
 * @property int $coupon_id
 * @property int $tenant_id
 * @property int|null $platform_invoice_id
 */
class CouponRedemption extends Model
{
    protected $fillable = ['coupon_id', 'tenant_id', 'platform_invoice_id'];

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
