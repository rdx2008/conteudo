<?php

namespace App\Models;

use App\Enums\VipStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $vip_plan_id
 * @property VipStatus $status
 * @property CarbonInterface $started_at
 * @property CarbonInterface $expires_at
 * @property int $credits_granted
 * @property int|null $order_id
 * @property int|null $granted_by
 * @property CarbonInterface|null $expiring_notified_at
 * @property-read VipPlan $plan
 * @property-read Customer $customer
 */
class VipSubscription extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'vip_plan_id', 'status', 'started_at', 'expires_at', 'credits_granted', 'order_id', 'granted_by', 'expiring_notified_at'];

    protected function casts(): array
    {
        return [
            'status' => VipStatus::class,
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'credits_granted' => 'integer',
            'expiring_notified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<VipPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(VipPlan::class, 'vip_plan_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Assinatura valendo agora.
     *
     * @param  Builder<VipSubscription>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('status', VipStatus::Active)->where('expires_at', '>', CarbonImmutable::now()->utc());
    }
}
