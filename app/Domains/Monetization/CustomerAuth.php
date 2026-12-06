<?php

namespace App\Domains\Monetization;

use App\Models\Customer;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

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

    /**
     * Link de entrada de uso único: a assinatura impede mexer no endereço e
     * a chave de uso único faz o link valer uma vez só (encaminhado ou
     * esquecido no histórico, não abre a conta de novo).
     */
    public function loginUrl(Customer $customer, string $redirect = '/conta', int $ttlMinutes = self::LINK_TTL_MINUTES): string
    {
        $nonce = Str::random(40);
        $expires = CarbonImmutable::now()->addMinutes($ttlMinutes);
        Cache::put($this->nonceKey($nonce), $customer->id, $expires);

        return TenantUrl::signed(
            $this->current->getOrFail(),
            'account.access',
            ['customer' => $customer->id, 'para' => $redirect, 'n' => $nonce],
            $expires,
        );
    }

    /** Gasta a chave do link. Falso se já foi usada ou não é deste cliente. */
    public function consume(Customer $customer, string $nonce): bool
    {
        return $nonce !== '' && Cache::pull($this->nonceKey($nonce)) === $customer->id;
    }

    /**
     * Link para parar as mensagens (campanhas). Não entra na conta: só
     * desliga o WhatsApp, então pode valer por mais tempo.
     */
    public function optOutUrl(Customer $customer): string
    {
        return TenantUrl::signed(
            $this->current->getOrFail(),
            'account.optout',
            ['customer' => $customer->id],
            CarbonImmutable::now()->addDays(90),
        );
    }

    private function nonceKey(string $nonce): string
    {
        return 'customer-link:'.$this->current->getOrFail()->id.':'.hash('sha256', $nonce);
    }

    private function key(): string
    {
        return 'customer.'.$this->current->getOrFail()->id;
    }
}
