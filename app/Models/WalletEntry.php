<?php

namespace App\Models;

use App\Enums\WalletEntryType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Lançamento da carteira. Imutável: correções são feitas com um novo
 * lançamento, nunca editando ou apagando um existente.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int $lot_id
 * @property string $kind
 * @property WalletEntryType $type
 * @property int $minutes
 * @property int|null $booking_id
 * @property string|null $note
 * @property int|null $actor_id
 * @property Carbon $created_at
 * @property-read WalletLot $lot
 */
class WalletEntry extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['customer_id', 'lot_id', 'kind', 'type', 'minutes', 'booking_id', 'note', 'actor_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Lançamentos da carteira não podem ser alterados.'));
        static::deleting(fn () => throw new LogicException('Lançamentos da carteira não podem ser apagados.'));
    }

    protected function casts(): array
    {
        return [
            'type' => WalletEntryType::class,
            'minutes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<WalletLot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(WalletLot::class, 'lot_id');
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
