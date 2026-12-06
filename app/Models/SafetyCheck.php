<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Acompanhamento de um atendimento pelo contato de confiança.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $booking_id
 * @property string $token link sem login para "terminei" ou "preciso de ajuda"
 * @property Carbon|null $started_at
 * @property Carbon|null $reminded_at
 * @property Carbon $due_at até quando ela precisa confirmar
 * @property Carbon|null $ok_at
 * @property Carbon|null $help_at
 * @property Carbon|null $alerted_at
 * @property-read Booking $booking
 */
class SafetyCheck extends Model
{
    use BelongsToTenant;

    protected $fillable = ['booking_id', 'token', 'started_at', 'reminded_at', 'due_at', 'ok_at', 'help_at', 'alerted_at'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'reminded_at' => 'datetime',
            'due_at' => 'datetime',
            'ok_at' => 'datetime',
            'help_at' => 'datetime',
            'alerted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** Ainda acompanhando: nem confirmou, nem virou alerta. */
    public function isOpen(): bool
    {
        return $this->ok_at === null && $this->alerted_at === null;
    }
}
