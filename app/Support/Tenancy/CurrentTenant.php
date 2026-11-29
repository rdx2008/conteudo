<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;

/**
 * Tenant do request ou job atual.
 *
 * Registrado como `scoped` no container: é descartado ao fim de cada
 * request e entre jobs da fila, então um job nunca herda o tenant do
 * anterior.
 */
final class CurrentTenant
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    /** @throws MissingTenantException */
    public function getOrFail(): Tenant
    {
        return $this->tenant ?? throw new MissingTenantException;
    }

    /**
     * Executa um trecho no contexto de outro tenant e restaura o anterior,
     * mesmo se o trecho lançar exceção.
     *
     * @template T
     *
     * @param  callable(Tenant): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback($tenant);
        } finally {
            $this->tenant = $previous;
        }
    }
}
