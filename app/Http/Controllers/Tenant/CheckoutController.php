<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Payments\Checkout;
use App\Enums\BookingStatus;
use App\Enums\ChargeStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Order;
use App\Support\Cpf;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Checkout público (escopo T9). O pedido é identificado por um token
 * longo no link, sem login. Pix aparece aqui mesmo; cartão abre a página
 * segura do Asaas, então a plataforma nunca recebe número de cartão.
 */
final class CheckoutController extends Controller
{
    public function __construct(
        private readonly Checkout $checkout,
        private readonly CurrentTenant $current,
    ) {}

    /** Botão "Pagar agora" do link do agendamento. */
    public function forBooking(Request $request, string $token): RedirectResponse
    {
        $booking = Booking::query()->with(['customer', 'service'])->where('manage_token', $token)->firstOrFail();
        $order = $this->checkout->orderForBooking($booking, deposit: $request->boolean('deposit'));

        return to_route('checkout.show', ['token' => $order->token]);
    }

    public function show(string $token): View
    {
        $order = $this->order($token);
        $booking = $this->booking($order);
        $pix = $order->payments
            ->where('method', PaymentMethod::Pix)
            ->where('status', ChargeStatus::Pending)
            ->sortByDesc('id')
            ->first();

        return view('tenant.checkout.show', [
            'tenant' => $this->current->getOrFail(),
            'order' => $order,
            'items' => $order->items,
            'pix' => $pix,
            'methods' => $this->checkout->isAvailable() ? $this->checkout->enabledMethods() : [],
            'needsCpf' => ! Cpf::isValid($order->customer->getAttribute('document')),
            'foreignPayers' => $this->checkout->acceptsForeignPayers(),
            'maskedCpf' => Cpf::mask((string) $order->customer->getAttribute('document')),
            'bookingToken' => $booking?->manage_token,
            // Só o pré-pagamento obrigatório libera o horário no prazo.
            'releasesSlot' => $booking?->status === BookingStatus::PendingPayment,
            'expiresAt' => $order->expires_at?->copy()->setTimezone($this->current->getOrFail()->timezone),
        ]);
    }

    public function pay(Request $request, string $token): RedirectResponse
    {
        $order = $this->order($token);

        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'cpf' => ['nullable', 'string', 'max:20'],
            'foreign' => ['sometimes', 'boolean'],
        ]);

        $payment = $this->checkout->start(
            $order,
            PaymentMethod::from($data['method']),
            $data['cpf'] ?? null,
            (bool) ($data['foreign'] ?? false),
        );

        if ($payment->method === PaymentMethod::CreditCard && $payment->invoice_url !== null) {
            return redirect()->away($payment->invoice_url);
        }

        return to_route('checkout.show', ['token' => $order->token]);
    }

    /** Consulta leve para a página do Pix perceber o pagamento sozinha. */
    public function status(string $token): JsonResponse
    {
        $order = $this->order($token);

        return response()->json([
            'status' => $order->status->value,
            'paid' => $order->status === OrderStatus::Paid,
        ]);
    }

    private function order(string $token): Order
    {
        return Order::query()
            ->with(['customer', 'items', 'payments'])
            ->where('token', $token)
            ->firstOrFail();
    }

    private function booking(Order $order): ?Booking
    {
        $item = $order->items->firstWhere('purchasable_type', 'booking');

        return $item === null ? null : Booking::query()->find($item->purchasable_id);
    }
}
