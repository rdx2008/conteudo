<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Campanha de mensagens da profissional para um grupo de clientes.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $created_by
 * @property string $segment
 * @property string $body
 * @property int $total
 * @property Carbon $created_at
 */
class Campaign extends Model
{
    use BelongsToTenant;

    protected $fillable = ['segment', 'body', 'total', 'created_by'];

    protected function casts(): array
    {
        return ['total' => 'integer'];
    }
}
