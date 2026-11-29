<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Instância da Evolution API da profissional (escopo T14). O token da
 * instância é criptografado e nunca vai para o navegador.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $instance_name
 * @property string|null $token
 * @property string $state open, connecting ou close
 * @property string|null $phone
 * @property CarbonInterface|null $connected_at
 * @property CarbonInterface|null $checked_at
 * @property string|null $last_error
 */
class WhatsAppInstance extends Model
{
    use BelongsToTenant;

    protected $table = 'whatsapp_instances';

    protected $fillable = ['instance_name', 'token', 'state', 'phone', 'connected_at', 'checked_at', 'last_error'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'connected_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->state === 'open';
    }

    public function stateLabel(): string
    {
        return match ($this->state) {
            'open' => 'Conectado',
            'connecting' => 'Aguardando leitura do QR code',
            default => 'Desconectado',
        };
    }
}
