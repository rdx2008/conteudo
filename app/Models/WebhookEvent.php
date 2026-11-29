<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Evento recebido de um gateway. O par (provider, external_id) é único:
 * o mesmo evento entregue duas vezes é processado uma vez só.
 *
 * @property int $id
 * @property string $provider
 * @property string $external_id
 * @property string|null $event
 * @property array<string, mixed> $payload
 * @property Carbon|null $processed_at
 * @property string|null $error
 */
class WebhookEvent extends Model
{
    protected $fillable = ['provider', 'external_id', 'event', 'payload', 'processed_at', 'error'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
