<?php

namespace App\Domains\Domains;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Data de vencimento do registro do domínio pelo RDAP (escopo P8).
 * Domínios .br vão direto no Registro.br; os outros pelo rdap.org.
 */
class RdapClient
{
    public function expiresAt(string $domain): ?CarbonImmutable
    {
        $registrable = $this->registrable($domain);
        $base = str_ends_with($registrable, '.br') ? 'https://rdap.registro.br/domain/' : 'https://rdap.org/domain/';

        try {
            $response = Http::timeout(10)->acceptJson()->get($base.$registrable);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        foreach ((array) $response->json('events', []) as $event) {
            if (is_array($event) && ($event['eventAction'] ?? null) === 'expiration' && is_string($event['eventDate'] ?? null)) {
                return CarbonImmutable::parse($event['eventDate']);
            }
        }

        return null;
    }

    /**
     * Situação do registro no RDAP: "available" (o registro respondeu que
     * não existe), "registered" (existe, com o vencimento quando informado)
     * ou "unknown" (limite de consultas, instabilidade ou domínio sem RDAP).
     *
     * @return array{status: string, expiresAt: CarbonImmutable|null}
     */
    public function availability(string $domain): array
    {
        $registrable = $this->registrable($domain);
        $base = str_ends_with($registrable, '.br') ? 'https://rdap.registro.br/domain/' : 'https://rdap.org/domain/';

        try {
            $response = Http::timeout(8)->acceptJson()->get($base.$registrable);
        } catch (RequestException $e) {
            // Alguns RDAPs respondem 404 depois de um redirecionamento e o
            // cliente HTTP trata isso como erro: o status vale do mesmo jeito.
            $response = $e->response;
        } catch (Throwable) {
            return ['status' => 'unknown', 'expiresAt' => null];
        }

        if ($response->status() === 404) {
            return ['status' => 'available', 'expiresAt' => null];
        }

        if (! $response->successful()) {
            return ['status' => 'unknown', 'expiresAt' => null];
        }

        $expires = null;

        foreach ((array) $response->json('events', []) as $event) {
            if (is_array($event) && ($event['eventAction'] ?? null) === 'expiration' && is_string($event['eventDate'] ?? null)) {
                $expires = CarbonImmutable::parse($event['eventDate']);
            }
        }

        return ['status' => 'registered', 'expiresAt' => $expires];
    }

    /** Tira o "www." e subdomínios: o registro é do domínio de 2º nível. */
    public function registrable(string $host): string
    {
        $parts = explode('.', strtolower($host));
        // Sufixos de dois níveis comuns (com.br, net.br...): mantém 3 partes.
        $keep = count($parts) >= 3 && strlen($parts[count($parts) - 2]) <= 3 && strlen($parts[count($parts) - 1]) === 2 ? 3 : 2;

        return implode('.', array_slice($parts, -$keep));
    }
}
