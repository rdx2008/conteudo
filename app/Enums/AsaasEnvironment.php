<?php

namespace App\Enums;

enum AsaasEnvironment: string
{
    case Sandbox = 'sandbox';
    case Production = 'production';

    public function baseUrl(): string
    {
        return match ($this) {
            self::Sandbox => 'https://api-sandbox.asaas.com/v3',
            self::Production => 'https://api.asaas.com/v3',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Sandbox => 'Sandbox (testes)',
            self::Production => 'Produção',
        };
    }

    /**
     * Ambiente pelo prefixo da chave: $aact_prod_ ou $aact_hmlg_.
     * Chaves antigas sem prefixo devolvem null e são testadas nos dois.
     */
    public static function guessFromKey(string $key): ?self
    {
        return match (true) {
            str_starts_with($key, '$aact_prod_') => self::Production,
            str_starts_with($key, '$aact_hmlg_') => self::Sandbox,
            default => null,
        };
    }
}
