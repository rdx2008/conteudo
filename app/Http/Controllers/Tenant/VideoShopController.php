<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Payments\Checkout;
use App\Domains\Payments\CheckoutException;
use App\Domains\Scheduling\Wallet;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Concerns\ResolvesBuyer;
use App\Models\Service;
use App\Models\VideoPack;
use App\Models\VideoSession;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Vídeo chamada para o cliente (escopo T12): minutos, pacotes, serviços
 * para agendar e minhas sessões.
 */
final class VideoShopController extends Controller
{
    use ResolvesBuyer;

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $auth,
        private readonly Checkout $checkout,
    ) {}

    public function index(Wallet $wallet): View
    {
        $customer = $this->auth->current();

        return view('tenant.video.index', [
            'tenant' => $this->current->getOrFail(),
            'customer' => $customer,
            'balance' => $customer !== null ? $wallet->balance($customer, Wallet::KIND_VIDEO) : 0,
            'packs' => VideoPack::query()->active()->orderBy('minutes')->get(),
            'services' => Service::query()->where('is_active', true)->where('is_video', true)->orderBy('duration_minutes')->get(),
            'sessions' => $customer === null ? collect() : VideoSession::query()
                ->with('booking.service')
                ->where('customer_id', $customer->id)
                ->latest('scheduled_start')
                ->limit(20)
                ->get(),
            'canSell' => $this->checkout->isAvailable(),
        ]);
    }

    public function buy(Request $request, VideoPack $pack): RedirectResponse
    {
        abort_unless($pack->is_active, 404);

        if (! $this->checkout->isAvailable()) {
            throw new CheckoutException('O pagamento online está indisponível no momento. Fale com a profissional.');
        }

        $order = $this->checkout->orderForProduct($this->buyer($request), 'video_pack', $pack, 'Vídeo chamada · '.$pack->name.' · '.$pack->minutes.' min', $pack->price_cents);

        return to_route('checkout.show', ['token' => $order->token]);
    }
}
