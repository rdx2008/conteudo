<?php

namespace App\Models;

use App\Enums\AsaasEnvironment;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Conta Asaas da profissional (decisão D3). A chave e o token do webhook
 * são criptografados com a APP_KEY e nunca saem para o navegador: a tela
 * mostra só os 4 últimos caracteres (asaas_key_hint).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string|null $asaas_api_key
 * @property string|null $asaas_key_hint
 * @property AsaasEnvironment|null $environment
 * @property string|null $account_name
 * @property string|null $webhook_id
 * @property string|null $webhook_token
 * @property bool $pix_enabled
 * @property bool $card_enabled
 * @property Carbon|null $validated_at
 * @property Carbon|null $last_error_at
 * @property string|null $last_error
 */
class TenantPaymentSettings extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_payment_settings';

    protected $fillable = [
        'asaas_api_key',
        'asaas_key_hint',
        'environment',
        'account_name',
        'webhook_id',
        'webhook_token',
        'pix_enabled',
        'card_enabled',
        'validated_at',
        'last_error_at',
        'last_error',
    ];

    protected $hidden = ['asaas_api_key', 'webhook_token'];

    protected function casts(): array
    {
        return [
            'asaas_api_key' => 'encrypted',
            'webhook_token' => 'encrypted',
            'environment' => AsaasEnvironment::class,
            'pix_enabled' => 'boolean',
            'card_enabled' => 'boolean',
            'validated_at' => 'datetime',
            'last_error_at' => 'datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->asaas_api_key !== null && $this->environment !== null && $this->validated_at !== null;
    }

    /** Pode cobrar agora: conectada, sem erro de credencial e com algum método ligado. */
    public function canCharge(): bool
    {
        return $this->isConnected()
            && $this->last_error_at === null
            && ($this->pix_enabled || $this->card_enabled);
    }
}
