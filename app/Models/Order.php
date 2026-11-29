<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Pedido de um cliente final. Substitui o pedido do WooCommerce.
 * Nesta fase o único item vendável é o agendamento; pacotes, VIP, packs
 * e minutos entram como novos tipos de item nas próximas fases.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property string $number
 * @property string $token
 * @property OrderStatus $status
 * @property int $total_cents
 * @property Carbon|null $paid_at
 * @property Carbon|null $expires_at
 * @property-read Customer $customer
 */
class Order extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'number', 'status', 'total_cents', 'paid_at', 'expires_at'];

    protected $hidden = ['token'];

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->token ??= Str::random(48);
            $order->number ??= strtoupper(Str::random(8));
        });
    }

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'total_cents' => 'integer',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function isPayable(): bool
    {
        return $this->status === OrderStatus::Open && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
