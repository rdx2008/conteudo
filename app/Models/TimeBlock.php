<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Bloqueio na agenda, em hora local. Sem horário, bloqueia o dia inteiro.
 *
 * @property int $id
 * @property int $tenant_id
 * @property Carbon $date
 * @property string|null $start_time
 * @property string|null $end_time
 * @property string|null $reason
 */
class TimeBlock extends Model
{
    use BelongsToTenant;

    protected $fillable = ['staff_id', 'date', 'start_time', 'end_time', 'reason'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function isFullDay(): bool
    {
        return $this->start_time === null || $this->end_time === null;
    }
}
