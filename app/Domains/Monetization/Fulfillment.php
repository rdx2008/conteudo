<?php

namespace App\Domains\Monetization;

use App\Domains\Messaging\CustomerNotifier;
use App\Domains\Video\VideoPackSales;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Package;
use App\Models\VaultItem;
use App\Models\VideoPack;
use App\Models\VipPlan;
use Illuminate\Support\Facades\DB;

/**
 * Efeito de cada produto pago (escopo T9): pacote vira crédito, VIP
 * ativa a assinatura, pack libera o acesso. Cada efeito é idempotente
 * pelo pedido, então um webhook repetido não concede duas vezes.
 */
final class Fulfillment
{
    public const TYPES = ['package', 'vip_plan', 'vault_item', 'video_pack'];

    public function __construct(
        private readonly PackageSales $packages,
        private readonly VipMemberships $vip,
        private readonly VaultAccess $vault,
        private readonly VideoPackSales $video,
    ) {}

    public function apply(Order $order, OrderItem $item): void
    {
        $customer = $order->customer;

        match ($item->purchasable_type) {
            'package' => $this->packages->grant($customer, Package::query()->findOrFail($item->purchasable_id), $order),
            'vip_plan' => $this->vip->subscribe($customer, VipPlan::query()->findOrFail($item->purchasable_id), $order),
            'video_pack' => $this->video->grant($customer, VideoPack::query()->findOrFail($item->purchasable_id), $order),
            'vault_item' => $this->vault->grant($customer, VaultItem::query()->findOrFail($item->purchasable_id), 'purchase', $order),
            default => null,
        };

        DB::afterCommit(fn () => app(CustomerNotifier::class)->purchaseConfirmed($order));
    }
}
