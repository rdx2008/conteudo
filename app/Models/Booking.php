<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Agendamento. Substitui o CPT massage_booking.
 * starts_at e ends_at em UTC; a exibição converte para o fuso do tenant.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $service_id
 * @property int|null $staff_id
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 * @property BookingStatus $status
 * @property PaymentStatus $payment_status
 * @property int $price_cents
 * @property int $paid_cents
 * @property int $credit_minutes_used
 * @property int $reschedule_count
 * @property CarbonInterface|null $payment_due_at
 * @property string $manage_token
 * @property CarbonInterface|null $confirmed_by_client_at
 * @property CarbonInterface|null $reminder_sent_at
 * @property CarbonInterface|null $proposed_starts_at
 * @property string|null $cancel_reason
 * @property BookingSource $source
 * @property string|null $notes
 * @property string|null $origin
 * @property Carbon $created_at
 * @property-read Customer $customer
 * @property-read Service $service
 */
class Booking extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'customer_id',
        'service_id',
        'staff_id',
        'starts_at',
        'ends_at',
        'status',
        'payment_status',
        'price_cents',
        'paid_cents',
        'credit_minutes_used',
        'reschedule_count',
        'payment_due_at',
        'confirmed_by_client_at',
        'reminder_sent_at',
        'proposed_starts_at',
        'cancel_reason',
        'source',
        'notes',
        'origin',
    ];

    protected $hidden = ['manage_token'];

    /** Padrões do banco já no model recém-criado (sem precisar de refresh). */
    protected $attributes = [
        'paid_cents' => 0,
        'credit_minutes_used' => 0,
        'reschedule_count' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (Booking $booking): void {
            $booking->manage_token ??= Str::random(48);
        });
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => BookingStatus::class,
            'payment_status' => PaymentStatus::class,
            'source' => BookingSource::class,
            'price_cents' => 'integer',
            'paid_cents' => 'integer',
            'credit_minutes_used' => 'integer',
            'reschedule_count' => 'integer',
            'payment_due_at' => 'datetime',
            'confirmed_by_client_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'proposed_starts_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasMany<BookingStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('id');
    }

    /**
     * Agendamentos que ocupam a agenda e cruzam o intervalo [start, end).
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $start, \DateTimeInterface $end): void
    {
        // O Eloquent grava a data sem converter o fuso: tudo em UTC.
        $query->whereIn('status', BookingStatus::activeValues())
            ->where('starts_at', '<', CarbonImmutable::instance($end)->utc())
            ->where('ends_at', '>', CarbonImmutable::instance($start)->utc());
    }

    public function durationMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at, true);
    }

    /**
     * Minutos já cobertos pelo cliente: crédito usado mais o valor pago
     * convertido proporcionalmente em minutos do serviço.
     */
    public function coveredMinutes(): int
    {
        $money = 0;

        if ($this->paid_cents > 0 && $this->price_cents > 0) {
            $money = (int) round($this->durationMinutes() * min(1, $this->paid_cents / $this->price_cents));
        }

        return min($this->durationMinutes(), $this->credit_minutes_used + $money);
    }

    /** Valor do sinal para o percentual dado (nunca mais que o preço). */
    public function depositCents(int $percent): int
    {
        return min($this->price_cents, (int) round($this->price_cents * $percent / 100));
    }

    /** Já pagou parte (sinal), mas ainda falta o restante. */
    public function hasPartialPayment(): bool
    {
        return $this->paid_cents > 0 && ! $this->isCovered();
    }

    /** Pago, coberto por crédito ou gratuito. */
    public function isCovered(): bool
    {
        return $this->price_cents === 0
            || $this->payment_status === PaymentStatus::Paid
            || $this->credit_minutes_used >= $this->durationMinutes();
    }
}
