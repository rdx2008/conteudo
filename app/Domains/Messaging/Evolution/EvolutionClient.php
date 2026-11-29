<?php

namespace App\Domains\Messaging\Evolution;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da Evolution API v2 (WhatsApp).
 *
 * Usa a chave global do servidor (EVOLUTION_API_KEY), que só existe em
 * variável de ambiente. Ela vale para todas as instâncias: a da agência e
 * a de cada profissional.
 */
final class EvolutionClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $key,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            rtrim((string) config('services.evolution.url'), '/'),
            (string) config('services.evolution.key'),
        );
    }

    public function configured(): bool
    {
        return $this->url !== '' && $this->key !== '';
    }

    /**
     * Cria a instância. Devolve o token (hash) dela.
     *
     * @throws EvolutionException
     */
    public function createInstance(string $name): ?string
    {
        $data = $this->send('post', '/instance/create', [
            'instanceName' => $name,
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
        ]);

        $hash = $data['hash'] ?? null;

        if (is_array($hash)) {
            $hash = $hash['apikey'] ?? null;
        }

        return is_string($hash) ? $hash : null;
    }

    /**
     * Pede o QR code de conexão.
     *
     * @return array{qr: string|null, pairingCode: string|null}
     *
     * @throws EvolutionException
     */
    public function connect(string $name): array
    {
        $data = $this->send('get', '/instance/connect/'.rawurlencode($name));
        $qr = $data['base64'] ?? null;
        $pairing = $data['pairingCode'] ?? null;

        return [
            'qr' => is_string($qr) && $qr !== '' ? $qr : null,
            'pairingCode' => is_string($pairing) && $pairing !== '' ? $pairing : null,
        ];
    }

    /**
     * open, connecting ou close.
     *
     * @throws EvolutionException 404 se a instância não existe
     */
    public function state(string $name): string
    {
        $data = $this->send('get', '/instance/connectionState/'.rawurlencode($name));
        $state = $data['instance']['state'] ?? $data['state'] ?? 'close';

        return in_array($state, ['open', 'connecting'], true) ? $state : 'close';
    }

    /** Número conectado na instância (só dígitos), se a API informar. */
    public function ownerNumber(string $name): ?string
    {
        try {
            $data = $this->send('get', '/instance/fetchInstances', ['instanceName' => $name]);
        } catch (EvolutionException) {
            return null;
        }

        $item = array_is_list($data) ? ($data[0] ?? []) : $data;
        $item = $item['instance'] ?? $item;
        $jid = $item['ownerJid'] ?? $item['owner'] ?? $item['number'] ?? null;

        if (! is_string($jid) || $jid === '') {
            return null;
        }

        $digits = (string) preg_replace('/\D/', '', strstr($jid, '@', true) ?: $jid);

        return $digits !== '' ? $digits : null;
    }

    /** @throws EvolutionException */
    public function logout(string $name): void
    {
        $this->send('delete', '/instance/logout/'.rawurlencode($name));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EvolutionException
     */
    public function sendText(string $name, string $number, string $text): array
    {
        return $this->send('post', '/message/sendText/'.rawurlencode($name), [
            'number' => $number,
            'text' => $text,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     *
     * @throws EvolutionException
     */
    private function send(string $method, string $path, array $payload = []): array
    {
        if (! $this->configured()) {
            throw new EvolutionException('A Evolution API não está configurada (EVOLUTION_API_URL e EVOLUTION_API_KEY).');
        }

        try {
            /** @var Response $response */
            $response = $this->http()->{$method}($path, $payload);
        } catch (ConnectionException) {
            throw new EvolutionException('Não foi possível falar com o servidor do WhatsApp. Tente de novo em instantes.');
        }

        if ($response->failed()) {
            throw new EvolutionException($this->errorMessage($response), $response->status());
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->url)
            ->withHeaders(['apikey' => $this->key])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(20);
    }

    private function errorMessage(Response $response): string
    {
        $body = $response->json();
        $detail = $body['response']['message'] ?? $body['message'] ?? $body['error'] ?? null;

        if (is_array($detail)) {
            $detail = implode(' ', array_filter(array_map(
                fn ($m): string => is_scalar($m) ? (string) $m : (string) json_encode($m),
                $detail,
            )));
        }

        $detail = is_string($detail) && $detail !== '' ? mb_substr($detail, 0, 200) : 'sem detalhes';

        return sprintf('WhatsApp respondeu HTTP %d: %s', $response->status(), $detail);
    }
}
