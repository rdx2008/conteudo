<?php

namespace App\Support\Tenancy;

/**
 * Padrão de host usado nas rotas de profissional.
 *
 * As rotas de tenant aceitam qualquer host, exceto os hosts fixos da
 * plataforma. Sem essa exclusão, uma rota de tenant como /entrar
 * "capturaria" o host do painel admin, dependendo da ordem em que os
 * pacotes registram rotas.
 */
final class HostPattern
{
    public const PARAMETER = 'tenantHost';

    /** @return list<string> */
    public static function reservedHosts(): array
    {
        /** @var array<string, string> $hosts */
        $hosts = config('platform.hosts', []);

        return array_values(array_unique(array_map('strtolower', array_filter($hosts))));
    }

    /** Regex do parâmetro de domínio das rotas de tenant. */
    public static function tenant(): string
    {
        $reserved = array_map(
            fn (string $host): string => preg_quote($host, '#'),
            self::reservedHosts(),
        );

        $exclusion = $reserved === [] ? '' : '(?!(?:'.implode('|', $reserved).')$)';

        return $exclusion.'[A-Za-z0-9.-]+';
    }

    public static function normalize(string $host): string
    {
        $host = strtolower(trim($host));
        $host = (string) preg_replace('/:\d+$/', '', $host);

        return rtrim($host, '.');
    }
}
