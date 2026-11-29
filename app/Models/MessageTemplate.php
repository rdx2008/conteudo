<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Texto de mensagem editado pela profissional. Sem linha para a chave,
 * vale o padrão de App\Domains\Messaging\Templates.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $key
 * @property string $body
 */
class MessageTemplate extends Model
{
    use BelongsToTenant;

    protected $fillable = ['key', 'body'];
}
