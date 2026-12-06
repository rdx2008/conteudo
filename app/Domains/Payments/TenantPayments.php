<?php

namespace App\Domains\Payments;

use App\Domains\Payments\Asaas\AsaasClient;
use App\Domains\Payments\Asaas\AsaasException;
use App\Enums\AsaasEnvironment;
use App\Models\Tenant;
use App\Models\TenantPaymentSettings;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Conta Asaas da profissional atual (escopo T9, decisão D3).
 *
 * Conectar = validar a chave, descobrir o ambiente e registrar o webhook
 * na conta dela apontando para a plataforma, com um token exclusivo.
 */
final class TenantPayments
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function settings(): TenantPaymentSettings
    {
        return TenantPaymentSettings::query()->firstOrNew([]);
    }

    /**
     * @throws AsaasException chave recusada ou webhook não registrado
     */
    public function connect(string $apiKey, string $notificationEmail): TenantPaymentSettings
    {
        $apiKey = trim($apiKey);
        $tenant = $this->current->getOrFail();
        $settings = $this->settings();

        $client = AsaasClient::detect($apiKey);
        $token = Str::random(48);
        $webhookId = $client->registerWebhook(self::webhookUrl($tenant), $token, $notificationEmail);

        // Webhook da chave anterior, se era outra conta: melhor esforço.
        if ($settings->exists && $settings->asaas_api_key !== null && $settings->asaas_api_key !== $apiKey) {
            $this->forgetOldWebhook($settings);
        }

        $settings->fill([
            'asaas_api_key' => $apiKey,
            'asaas_key_hint' => mb_substr($apiKey, -4),
            'environment' => $client->environment,
            'account_name' => $client->accountName(),
            'webhook_id' => $webhookId,
            'webhook_token' => $token,
            'validated_at' => CarbonImmutable::now(),
            'last_error_at' => null,
            'last_error' => null,
        ])->save();

        return $settings;
    }

    public function disconnect(): void
    {
        $settings = $this->settings();

        if (! $settings->exists) {
            return;
        }

        $this->forgetOldWebhook($settings);

        $settings->fill([
            'asaas_api_key' => null,
            'asaas_key_hint' => null,
            'environment' => null,
            'account_name' => null,
            'webhook_id' => null,
            'webhook_token' => null,
            'validated_at' => null,
            'last_error_at' => null,
            'last_error' => null,
        ])->save();
    }

    /** @param  array{pix_enabled: bool, card_enabled: bool, foreign_payers: bool}  $methods */
    public function updateMethods(array $methods): TenantPaymentSettings
    {
        $settings = $this->settings();
        $settings->fill($methods)->save();

        return $settings;
    }

    /** Cobrança discreta: texto neutro no lugar do nome do serviço. */
    public function updateDiscretion(bool $discreet, ?string $label): TenantPaymentSettings
    {
        $settings = $this->settings();
        $settings->fill(['discreet_billing' => $discreet, 'billing_label' => $label])->save();

        return $settings;
    }

    /**
     * Cliente da API com a chave dela. Só existe com a conta conectada.
     *
     * @throws AsaasException
     */
    public function client(): AsaasClient
    {
        $settings = $this->settings();

        if (! $settings->isConnected() || $settings->asaas_api_key === null || $settings->environment === null) {
            throw new AsaasException('O pagamento online não está configurado.');
        }

        return new AsaasClient($settings->asaas_api_key, $settings->environment);
    }

    /**
     * Chave recusada (401/403): bloqueia o checkout até ela reconectar.
     * O aviso aparece no painel dela e na lista do admin.
     */
    public function reportFailure(AsaasException $e): void
    {
        if (! $e->isAuthError()) {
            return;
        }

        $settings = $this->settings();

        if ($settings->exists) {
            $settings->forceFill([
                'last_error_at' => CarbonImmutable::now(),
                'last_error' => mb_substr($e->getMessage(), 0, 255),
            ])->save();
        }
    }

    public static function webhookUrl(Tenant $tenant): string
    {
        return route('platform.webhooks.asaas.tenant', ['tenant' => $tenant->id]);
    }

    private function forgetOldWebhook(TenantPaymentSettings $settings): void
    {
        if ($settings->asaas_api_key === null || $settings->environment === null || $settings->webhook_id === null) {
            return;
        }

        try {
            (new AsaasClient($settings->asaas_api_key, $settings->environment))->deleteWebhook($settings->webhook_id);
        } catch (Throwable) {
            // Chave antiga já revogada: o webhook órfão para de receber
            // aceite porque o token dele não existe mais aqui.
        }
    }

    /** Ambiente atual, para exibir. */
    public function environment(): ?AsaasEnvironment
    {
        return $this->settings()->environment;
    }
}
