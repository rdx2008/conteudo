<?php

namespace App\Domains\Video;

use App\Domains\Scheduling\Wallet;
use App\Enums\WalletEntryType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\VideoPack;
use App\Models\VideoPackSale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Pacote de minutos vendido ou concedido: vira lote na carteira de vídeo. */
final class VideoPackSales
{
    public function __construct(private readonly Wallet $wallet) {}

    /** Idempotente por pedido. */
    public function grant(Customer $customer, VideoPack $pack, ?Order $order = null, ?int $actorId = null): VideoPackSale
    {
        if ($order !== null) {
            $existing = VideoPackSale::query()->where('order_id', $order->id)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($customer, $pack, $order, $actorId): VideoPackSale {
            $expiresAt = $pack->validity_days > 0 ? CarbonImmutable::now()->addDays($pack->validity_days) : null;

            $lot = $this->wallet->grant(
                customer: $customer,
                minutes: $pack->minutes,
                expiresAt: $expiresAt,
                sourceType: 'video_pack',
                type: WalletEntryType::Credit,
                note: 'Minutos de vídeo: '.$pack->name.($order !== null ? ' · pedido '.$order->number : ' · concedido pela profissional'),
                actorId: $actorId,
                sourceId: $pack->id,
                kind: Wallet::KIND_VIDEO,
            );

            return VideoPackSale::query()->create([
                'customer_id' => $customer->id,
                'video_pack_id' => $pack->id,
                'order_id' => $order?->id,
                'wallet_lot_id' => $lot->id,
                'minutes' => $pack->minutes,
                'expires_at' => $expiresAt,
                'granted_by' => $actorId,
            ]);
        });
    }
}
