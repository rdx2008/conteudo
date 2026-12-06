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
 * @property bool $foreign_payers estrangeiro sem CPF paga com cartão
 * @property bool $discreet_billing descrição neutra na cobrança (padrão: ligada)
 * @property string|null $billing_label texto neutro escolhido por ela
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
        'foreign_payers',
        'discreet_billing',
        'billing_label',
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
            'foreign_payers' => 'boolean',
            'discreet_billing' => 'boolean',
            'validated_at' => 'datetime',
            'last_error_at' => 'datetime',
        ];
    }

    public const DEFAULT_BILLING_LABEL = 'Serviços de bem-estar';

    /**
     * Texto da cobrança que o cliente vê no Pix, na fatura e no comprovante.
     * Discreta: só o texto neutro e o número do pedido, sem nome de serviço.
     */
    public function chargeDescription(string $orderNumber, string $items): string
    {
        $discreet = $this->exists ? $this->discreet_billing : true;

        if (! $discreet) {
            return $items;
        }

        $label = trim((string) $this->billing_label);

        return sprintf('%s · Pedido %s', $label !== '' ? $label : self::DEFAULT_BILLING_LABEL, $orderNumber);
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
