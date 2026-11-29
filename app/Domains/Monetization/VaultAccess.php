<?php

namespace App\Domains\Monetization;

use App\Enums\VaultAccessTier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\VaultGrant;
use App\Models\VaultItem;
use App\Models\VaultMedia;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;

/**
 * Quem vê o quê nos packs (escopo T11).
 *
 * - Grátis: qualquer pessoa com a maioridade confirmada.
 * - VIP: assinante com acesso ao Vault, ou quem recebeu acesso.
 * - Compra avulsa: quem comprou ou recebeu acesso.
 *
 * As mídias saem só por URL assinada que vence em 30 minutos e é presa
 * ao cliente que a pediu.
 */
final class VaultAccess
{
    public const URL_TTL_MINUTES = 30;

    public function __construct(
        private readonly VipMemberships $vip,
        private readonly CurrentTenant $current,
    ) {}

    public function canView(?Customer $customer, VaultItem $item): bool
    {
        if ($item->access_tier === VaultAccessTier::Free) {
            return true;
        }

        if ($customer === null) {
            return false;
        }

        if ($this->hasGrant($customer, $item)) {
            return true;
        }

        return $item->access_tier === VaultAccessTier::Vip && $this->vip->hasVaultAccess($customer);
    }

    public function hasGrant(Customer $customer, VaultItem $item): bool
    {
        return VaultGrant::query()
            ->where('customer_id', $customer->id)
            ->where('vault_item_id', $item->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', CarbonImmutable::now()->utc()))
            ->exists();
    }

    /** Idempotente: um cliente tem no máximo um acesso por pack. */
    public function grant(Customer $customer, VaultItem $item, string $source, ?Order $order = null, ?int $actorId = null): VaultGrant
    {
        return VaultGrant::query()->firstOrCreate(
            ['customer_id' => $customer->id, 'vault_item_id' => $item->id],
            ['source' => $source, 'order_id' => $order?->id, 'granted_by' => $actorId],
        );
    }

    public function revoke(Customer $customer, VaultItem $item): void
    {
        VaultGrant::query()->where('customer_id', $customer->id)->where('vault_item_id', $item->id)->delete();
    }

    /** Link temporário da mídia, preso ao cliente (ou ao visitante, em pack grátis). */
    public function mediaUrl(VaultMedia $media, ?Customer $customer): string
    {
        if ($media->type === 'external' && $media->external_url !== null) {
            return $media->external_url;
        }

        return TenantUrl::signed(
            $this->current->getOrFail(),
            'vault.media',
            ['media' => $media->id, 'c' => $customer === null ? 0 : $customer->id],
            CarbonImmutable::now()->addMinutes(self::URL_TTL_MINUTES),
        );
    }
}
