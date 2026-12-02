<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Destaque de um anúncio: pago (fatura própria) ou cortesia da agência.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $directory_listing_id
 * @property int|null $boost_plan_id
 * @property int|null $platform_invoice_id
 * @property int $days
 * @property int $price_cents
 * @property string $status pending | active | expired | canceled
 * @property string $source paid | courtesy
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
class ListingBoost extends Model
{
    use BelongsToTenant;

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const EXPIRED = 'expired';

    public const CANCELED = 'canceled';

    protected $fillable = ['directory_listing_id', 'boost_plan_id', 'platform_invoice_id', 'days', 'price_cents', 'status', 'source', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'price_cents' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PlatformInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'platform_invoice_id');
    }
}
