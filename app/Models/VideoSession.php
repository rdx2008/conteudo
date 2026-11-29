<?php

namespace App\Models;

use App\Enums\VideoSessionStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sessão de vídeo chamada ligada a um agendamento (escopo T12).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $booking_id
 * @property int $customer_id
 * @property string $room_name
 * @property CarbonInterface $scheduled_start
 * @property int $scheduled_duration
 * @property VideoSessionStatus $status
 * @property CarbonInterface|null $pro_joined_at
 * @property CarbonInterface|null $client_joined_at
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $ended_at
 * @property CarbonInterface|null $last_hb_pro
 * @property CarbonInterface|null $last_hb_client
 * @property int $minutes_reserved
 * @property int $minutes_consumed
 * @property int $minutes_refunded
 * @property int $price_per_minute_cents
 * @property-read Booking $booking
 * @property-read Customer $customer
 */
class VideoSession extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'status' => 'scheduled',
        'minutes_consumed' => 0,
        'minutes_refunded' => 0,
    ];

    protected $fillable = [
        'booking_id', 'customer_id', 'room_name', 'scheduled_start', 'scheduled_duration', 'status',
        'pro_joined_at', 'client_joined_at', 'started_at', 'ended_at', 'last_hb_pro', 'last_hb_client',
        'minutes_reserved', 'minutes_consumed', 'minutes_refunded', 'price_per_minute_cents',
    ];

    protected function casts(): array
    {
        return [
            'status' => VideoSessionStatus::class,
            'scheduled_start' => 'datetime',
            'scheduled_duration' => 'integer',
            'pro_joined_at' => 'datetime',
            'client_joined_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'last_hb_pro' => 'datetime',
            'last_hb_client' => 'datetime',
            'minutes_reserved' => 'integer',
            'minutes_consumed' => 'integer',
            'minutes_refunded' => 'integer',
            'price_per_minute_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Minutos inteiros desde o início (até o fim, se já acabou). */
    public function elapsedMinutes(?CarbonInterface $now = null): int
    {
        if ($this->started_at === null) {
            return 0;
        }

        $ref = $this->ended_at ?? $now ?? CarbonImmutable::now();

        return max(0, intdiv((int) $this->started_at->diffInSeconds($ref, true), 60));
    }
}
