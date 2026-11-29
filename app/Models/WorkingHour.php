<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Faixa de atendimento num dia da semana, em hora local da profissional.
 * Intervalo de almoço = duas faixas no mesmo dia (09:00-12:00 e 13:00-18:00).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $staff_id
 * @property int $weekday 0 = domingo ... 6 = sábado
 * @property string $start_time HH:MM:SS
 * @property string $end_time HH:MM:SS
 * @property bool $is_active
 */
class WorkingHour extends Model
{
    use BelongsToTenant;

    protected $fillable = ['staff_id', 'weekday', 'start_time', 'end_time', 'is_active'];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
