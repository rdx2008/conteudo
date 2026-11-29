<?php

namespace App\Domains\Monetization;

use App\Domains\Scheduling\Wallet;
use App\Enums\WalletEntryType;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Models\Package;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pacotes de crédito (escopo T8): a venda vira um lote na carteira do
 * cliente, com a validade e os serviços do pacote. A expiração é a da
 * carteira (Wallet::expireLots).
 */
final class PackageSales
{
    public function __construct(private readonly Wallet $wallet) {}

    /** Idempotente por pedido: o mesmo pedido não concede duas vezes. */
    public function grant(Customer $customer, Package $package, ?Order $order = null, ?int $actorId = null): CustomerPackage
    {
        if ($order !== null) {
            $existing = CustomerPackage::query()->where('order_id', $order->id)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($customer, $package, $order, $actorId): CustomerPackage {
            $expiresAt = $package->validity_days > 0 ? CarbonImmutable::now()->addDays($package->validity_days) : null;

            $lot = $this->wallet->grant(
                customer: $customer,
                minutes: $package->minutes(),
                expiresAt: $expiresAt,
                sourceType: 'package',
                type: WalletEntryType::Credit,
                note: 'Pacote '.$package->name.($order !== null ? ' · pedido '.$order->number : ' · concedido pela profissional'),
                actorId: $actorId,
                sourceId: $package->id,
                serviceIds: $package->service_ids,
            );

            return CustomerPackage::query()->create([
                'customer_id' => $customer->id,
                'package_id' => $package->id,
                'order_id' => $order?->id,
                'wallet_lot_id' => $lot->id,
                'credits' => $package->credits,
                'expires_at' => $expiresAt,
                'granted_by' => $actorId,
            ]);
        });
    }
}
