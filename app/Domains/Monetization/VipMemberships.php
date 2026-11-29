<?php

namespace App\Domains\Monetization;

use App\Domains\Scheduling\Wallet;
use App\Enums\VipStatus;
use App\Enums\WalletEntryType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\VipPlan;
use App\Models\VipSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Planos VIP (escopo T10).
 *
 * - Renovar o mesmo plano com ele ativo soma o período ao fim do atual.
 * - Assinar outro plano encerra o anterior (replaced); os créditos que
 *   sobraram continuam na carteira, então somam com os novos.
 * - Créditos incluídos entram num lote com a validade do plano.
 */
final class VipMemberships
{
    public function __construct(private readonly Wallet $wallet) {}

    public function current(Customer $customer): ?VipSubscription
    {
        return VipSubscription::query()
            ->with('plan')
            ->where('customer_id', $customer->id)
            ->current()
            ->latest('expires_at')
            ->first();
    }

    public function hasVaultAccess(Customer $customer): bool
    {
        return $this->current($customer)?->plan->vault_access === true;
    }

    /** Idempotente por pedido. */
    public function subscribe(Customer $customer, VipPlan $plan, ?Order $order = null, ?int $actorId = null): VipSubscription
    {
        if ($order !== null) {
            $existing = VipSubscription::query()->where('order_id', $order->id)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($customer, $plan, $order, $actorId): VipSubscription {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            $now = CarbonImmutable::now();
            $active = $this->current($customer);
            $start = $now;

            if ($active !== null) {
                if ($active->vip_plan_id === $plan->id) {
                    // Renovação: o período novo começa quando o atual acaba.
                    $start = CarbonImmutable::instance($active->expires_at);
                }

                $active->forceFill(['status' => VipStatus::Replaced])->save();
            }

            $expires = $start->addDays($plan->period_days);

            if ($plan->credits > 0) {
                $creditExpiry = $plan->credit_validity_days > 0 ? $now->addDays($plan->credit_validity_days) : $expires;

                $this->wallet->grant(
                    customer: $customer,
                    minutes: $plan->credits * 60,
                    expiresAt: $creditExpiry,
                    sourceType: 'vip',
                    type: WalletEntryType::Credit,
                    note: 'Créditos do VIP '.$plan->name,
                    actorId: $actorId,
                    sourceId: $plan->id,
                    serviceIds: $plan->service_ids,
                );
            }

            return VipSubscription::query()->create([
                'customer_id' => $customer->id,
                'vip_plan_id' => $plan->id,
                'status' => VipStatus::Active,
                'started_at' => $active !== null && $active->vip_plan_id === $plan->id ? $active->started_at : $now,
                'expires_at' => $expires,
                'credits_granted' => $plan->credits,
                'order_id' => $order?->id,
                'granted_by' => $actorId,
            ]);
        });
    }

    public function cancel(VipSubscription $subscription): void
    {
        if ($subscription->status === VipStatus::Active) {
            $subscription->forceFill(['status' => VipStatus::Canceled])->save();
        }
    }

    /** Rotina diária: assinaturas vencidas. */
    public function expire(): int
    {
        return VipSubscription::query()
            ->where('status', VipStatus::Active)
            ->where('expires_at', '<=', CarbonImmutable::now()->utc())
            ->update(['status' => VipStatus::Expired->value, 'updated_at' => CarbonImmutable::now()]);
    }
}
