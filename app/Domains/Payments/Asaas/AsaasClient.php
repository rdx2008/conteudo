<?php

namespace App\Domains\Payments\Asaas;

use App\Enums\AsaasEnvironment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da API v3 do Asaas.
 *
 * Sempre construído com a credencial explícita: a chave da profissional
 * (vendas aos clientes) ou a da agência (mensalidade, Fase 3). Nada aqui
 * lê chave de configuração global, para as duas contas nunca se misturarem.
 */
final class AsaasClient
{
    /** Eventos assinados no webhook da profissional. */
    public const WEBHOOK_EVENTS = [
        'PAYMENT_CONFIRMED',
        'PAYMENT_RECEIVED',
        'PAYMENT_OVERDUE',
        'PAYMENT_DELETED',
        'PAYMENT_REFUNDED',
    ];

    public function __construct(
        private readonly string $apiKey,
        public readonly AsaasEnvironment $environment,
    ) {}

    /**
     * Descobre o ambiente da chave e confirma que ela funciona.
     *
     * @throws AsaasException chave inválida nos dois ambientes
     */
    public static function detect(string $apiKey): self
    {
        $guess = AsaasEnvironment::guessFromKey($apiKey);
        $candidates = $guess !== null ? [$guess] : [AsaasEnvironment::Production, AsaasEnvironment::Sandbox];
        $last = null;

        foreach ($candidates as $environment) {
            $client = new self($apiKey, $environment);

            try {
                $client->get('/finance/balance');

                return $client;
            } catch (AsaasException $e) {
                $last = $e;

                if (! $e->isAuthError()) {
                    throw $e;
                }
            }
        }

        throw new AsaasException('Chave não aceita pelo Asaas. Confira se copiou a chave de API inteira.', $last->status);
    }

    /** Nome da conta, só para exibição. Falha silenciosa: não é essencial. */
    public function accountName(): ?string
    {
        try {
            $info = $this->get('/myAccount/commercialInfo');
        } catch (AsaasException) {
            return null;
        }

        $name = $info['companyName'] ?? $info['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * Webhook da profissional apontando para a plataforma. Remove antes
     * qualquer webhook com a mesma URL, para não duplicar entregas.
     */
    public function registerWebhook(string $url, string $authToken, string $email): string
    {
        foreach ($this->listWebhooks() as $webhook) {
            if (($webhook['url'] ?? null) === $url && isset($webhook['id'])) {
                $this->deleteWebhook((string) $webhook['id']);
            }
        }

        $created = $this->post('/webhooks', [
            'name' => 'Plataforma MBP',
            'url' => $url,
            'email' => $email,
            'enabled' => true,
            'interrupted' => false,
            'apiVersion' => 3,
            'authToken' => $authToken,
            'sendType' => 'SEQUENTIALLY',
            'events' => self::WEBHOOK_EVENTS,
        ]);

        return (string) ($created['id'] ?? throw new AsaasException('O Asaas não devolveu o id do webhook.'));
    }

    /** @return list<array<string, mixed>> */
    public function listWebhooks(): array
    {
        $data = $this->get('/webhooks')['data'] ?? [];

        return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
    }

    public function deleteWebhook(string $id): void
    {
        $this->delete('/webhooks/'.rawurlencode($id));
    }

    /** Id do cliente com este CPF na conta dela, se já existir. */
    public function findCustomerByCpf(string $cpf): ?string
    {
        $data = $this->get('/customers?'.http_build_query(['cpfCnpj' => $cpf, 'limit' => 1]))['data'] ?? [];
        $first = is_array($data) ? ($data[0] ?? null) : null;

        return is_array($first) && isset($first['id']) ? (string) $first['id'] : null;
    }

    /**
     * @param  array{name: string, cpfCnpj: string|null, foreignCustomer?: bool|null, email?: string|null, mobilePhone?: string|null, externalReference?: string}  $data
     */
    public function createCustomer(array $data): string
    {
        $created = $this->post('/customers', [
            ...array_filter($data, fn ($v): bool => $v !== null && $v !== ''),
            // As mensagens ao cliente saem da plataforma, não do Asaas.
            'notificationDisabled' => true,
        ]);

        return (string) ($created['id'] ?? throw new AsaasException('O Asaas não devolveu o id do cliente.'));
    }

    /**
     * Cria a cobrança. No cartão, sem dados do cartão: o cliente paga na
     * página segura do próprio Asaas (invoiceUrl), então a plataforma não
     * toca em número de cartão.
     *
     * @return array<string, mixed>
     */
    public function createCharge(string $customerId, string $billingType, int $amountCents, string $dueDate, string $description, string $externalReference): array
    {
        return $this->post('/payments', [
            'customer' => $customerId,
            'billingType' => $billingType,
            'value' => round($amountCents / 100, 2),
            'dueDate' => $dueDate,
            'description' => mb_substr($description, 0, 500),
            'externalReference' => $externalReference,
        ]);
    }

    /** @return array{encodedImage: string, payload: string, expirationDate: string|null} */
    public function pixQrCode(string $chargeId): array
    {
        $qr = $this->get('/payments/'.rawurlencode($chargeId).'/pixQrCode');

        return [
            'encodedImage' => (string) ($qr['encodedImage'] ?? ''),
            'payload' => (string) ($qr['payload'] ?? ''),
            'expirationDate' => isset($qr['expirationDate']) ? (string) $qr['expirationDate'] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function getCharge(string $chargeId): array
    {
        return $this->get('/payments/'.rawurlencode($chargeId));
    }

    public function cancelCharge(string $chargeId): void
    {
        $this->delete('/payments/'.rawurlencode($chargeId));
    }

    /** @return array<string, mixed> */
    private function get(string $path): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->get($path));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->post($path, $body));
    }

    private function delete(string $path): void
    {
        $this->send(fn (PendingRequest $http): Response => $http->delete($path));
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<string, mixed>
     */
    private function send(callable $call): array
    {
        $http = Http::baseUrl($this->environment->baseUrl())
            ->withHeaders(['access_token' => $this->apiKey, 'User-Agent' => 'MBP-Plataforma'])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);

        try {
            $response = $call($http);
        } catch (ConnectionException) {
            throw new AsaasException('Não foi possível falar com o Asaas agora. Tente de novo em instantes.');
        }

        if ($response->successful()) {
            $json = $response->json();

            return is_array($json) ? $json : [];
        }

        throw new AsaasException(self::errorMessage($response), $response->status());
    }

    private static function errorMessage(Response $response): string
    {
        if ($response->status() === 401) {
            return 'O Asaas recusou a chave de API (401). Ela pode ter sido revogada.';
        }

        $errors = $response->json('errors');

        if (is_array($errors) && isset($errors[0]['description']) && is_string($errors[0]['description'])) {
            return 'Asaas: '.$errors[0]['description'];
        }

        return 'O Asaas respondeu com erro '.$response->status().'.';
    }
}
