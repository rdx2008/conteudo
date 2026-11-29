<?php

namespace App\Domains\Platform\Billing;

use App\Domains\Payments\Asaas\AsaasClient;
use App\Domains\Payments\Asaas\AsaasException;
use App\Enums\AsaasEnvironment;

/**
 * Conta Asaas da AGÊNCIA: só a mensalidade da plataforma (escopo P4).
 * Nunca usada para as vendas das profissionais (decisão D3).
 */
final class PlatformAsaas
{
    public function isConfigured(): bool
    {
        return $this->key() !== '';
    }

    /** @throws AsaasException */
    public function client(): AsaasClient
    {
        if (! $this->isConfigured()) {
            throw new AsaasException('A cobrança da plataforma ainda não está configurada (ASAAS_PLATFORM_API_KEY).');
        }

        return new AsaasClient($this->key(), $this->environment());
    }

    public function environment(): AsaasEnvironment
    {
        return AsaasEnvironment::tryFrom((string) config('services.asaas_platform.environment')) ?? AsaasEnvironment::Sandbox;
    }

    public function webhookToken(): string
    {
        return (string) config('services.asaas_platform.webhook_token');
    }

    private function key(): string
    {
        return trim((string) config('services.asaas_platform.key'));
    }
}
