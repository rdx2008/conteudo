<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Monetization\VipMemberships;
use App\Domains\Payments\Checkout;
use App\Domains\Payments\CheckoutException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Concerns\ResolvesBuyer;
use App\Models\Package;
use App\Models\Service;
use App\Models\VipPlan;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Vitrine de pacotes de crédito (escopo T8) e planos VIP (escopo T10),
 * com compra pelo checkout da profissional.
 */
final class ShopController extends Controller
{
    use ResolvesBuyer;

    public function __construct(
        private readonly Checkout $checkout,
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $auth,
    ) {}

    public function packages(): View
    {
        return view('tenant.shop.packages', [
            'tenant' => $this->current->getOrFail(),
            'packages' => Package::query()->active()->orderBy('price_cents')->get(),
            'serviceNames' => Service::query()->pluck('name', 'id'),
            'customer' => $this->auth->current(),
            'canSell' => $this->checkout->isAvailable(),
        ]);
    }

    public function vip(VipMemberships $memberships): View
    {
        $customer = $this->auth->current();

        return view('tenant.shop.vip', [
            'tenant' => $this->current->getOrFail(),
            'plans' => VipPlan::query()->active()->orderBy('price_cents')->get(),
            'serviceNames' => Service::query()->pluck('name', 'id'),
            'customer' => $customer,
            'current' => $customer !== null ? $memberships->current($customer) : null,
            'canSell' => $this->checkout->isAvailable(),
        ]);
    }

    public function buyPackage(Request $request, Package $package): RedirectResponse
    {
        abort_unless($package->is_active, 404);

        return $this->sell($request, 'package', $package, 'Pacote '.$package->name.' · '.$package->credits.' crédito(s)', $package->price_cents);
    }

    public function buyVip(Request $request, VipPlan $plan): RedirectResponse
    {
        abort_unless($plan->is_active, 404);

        return $this->sell($request, 'vip_plan', $plan, 'VIP '.$plan->name.' · '.$plan->period_days.' dias', $plan->price_cents);
    }

    private function sell(Request $request, string $type, Package|VipPlan $product, string $description, int $price): RedirectResponse
    {
        if (! $this->checkout->isAvailable()) {
            throw new CheckoutException('O pagamento online está indisponível no momento. Fale com a profissional.');
        }

        $order = $this->checkout->orderForProduct($this->buyer($request), $type, $product, $description, $price);

        return to_route('checkout.show', ['token' => $order->token]);
    }
}
