<?php

namespace App\Domains\Domains;

use Carbon\CarbonImmutable;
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

    /** Tira o "www." e subdomínios: o registro é do domínio de 2º nível. */
    public function registrable(string $host): string
    {
        $parts = explode('.', strtolower($host));
        // Sufixos de dois níveis comuns (com.br, net.br...): mantém 3 partes.
        $keep = count($parts) >= 3 && strlen($parts[count($parts) - 2]) <= 3 && strlen($parts[count($parts) - 1]) === 2 ? 3 : 2;

        return implode('.', array_slice($parts, -$keep));
    }
}
