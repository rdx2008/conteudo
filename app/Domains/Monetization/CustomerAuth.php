<?php

namespace App\Domains\Monetization;

use App\Models\Customer;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;

/**
 * Login do cliente final no site da profissional (escopo C1), por link
 * mágico: sem senha. A sessão guarda o cliente por profissional, então o
 * login num site não vale em outro.
 */
final class CustomerAuth
{
    public const LINK_TTL_MINUTES = 30;

    private ?Customer $resolved = null;

    private bool $loaded = false;

    public function __construct(private readonly CurrentTenant $current) {}

    public function current(): ?Customer
    {
        if (! $this->loaded) {
            $this->loaded = true;
            $id = session()->get($this->key());
            $this->resolved = is_int($id) ? Customer::query()->find($id) : null;

            if ($this->resolved?->is_blocked === true) {
                $this->resolved = null;
            }
        }

        return $this->resolved;
    }

    public function login(Customer $customer): void
    {
        session()->regenerate();
        session()->put($this->key(), $customer->id);
        $this->resolved = $customer;
        $this->loaded = true;
    }

    public function logout(): void
    {
        session()->forget($this->key());
        session()->regenerateToken();
        $this->resolved = null;
    }

    public function loginUrl(Customer $customer, string $redirect = '/conta', int $ttlMinutes = self::LINK_TTL_MINUTES): string
    {
        return TenantUrl::signed(
            $this->current->getOrFail(),
            'account.access',
            ['customer' => $customer->id, 'para' => $redirect],
            CarbonImmutable::now()->addMinutes($ttlMinutes),
        );
    }

    private function key(): string
    {
        return 'customer.'.$this->current->getOrFail()->id;
    }
}
