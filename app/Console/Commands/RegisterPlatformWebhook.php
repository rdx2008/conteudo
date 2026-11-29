<?php

namespace App\Console\Commands;

use App\Domains\Payments\Asaas\AsaasException;
use App\Domains\Platform\Billing\PlatformAsaas;
use Illuminate\Console\Command;

/**
 * Cadastra na conta Asaas da AGÊNCIA o webhook da mensalidade.
 * Rodar uma vez depois de definir ASAAS_PLATFORM_API_KEY e
 * ASAAS_PLATFORM_WEBHOOK_TOKEN (e de novo se trocar a chave).
 */
final class RegisterPlatformWebhook extends Command
{
    protected $signature = 'platform:asaas-webhook {email : E-mail que recebe os avisos de falha do Asaas}';

    protected $description = 'Registra o webhook da mensalidade na conta Asaas da agência';

    public function handle(PlatformAsaas $asaas): int
    {
        $token = $asaas->webhookToken();

        if (strlen($token) < 32) {
            $this->components->error('Defina ASAAS_PLATFORM_WEBHOOK_TOKEN com pelo menos 32 caracteres.');

            return self::FAILURE;
        }

        $url = route('platform.webhooks.asaas.platform');

        try {
            $id = $asaas->client()->registerWebhook($url, $token, (string) $this->argument('email'));
        } catch (AsaasException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Webhook {$id} registrado em {$url} ({$asaas->environment()->label()}).");

        return self::SUCCESS;
    }
}
