<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trilha de auditoria do agendamento. Sem tenant_id próprio: só é lida
 * pela relação Booking::history(), que já é isolada.
 *
 * @property int $id
 * @property int $booking_id
 * @property string|null $from
 * @property string $to
 * @property int|null $actor_id
 * @property string|null $note
 * @property Carbon $created_at
 * @property-read User|null $actor
 */
class BookingStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'booking_status_history';

    protected $fillable = ['booking_id', 'from', 'to', 'actor_id', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
