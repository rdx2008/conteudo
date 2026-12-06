<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Payments\Asaas\AsaasException;
use App\Domains\Payments\TenantPayments;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TenantPaymentSettings;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pagamentos (escopo T9): conta Asaas da profissional, métodos aceitos e
 * últimos pedidos. A chave nunca volta para o navegador.
 */
final class PaymentSettingsController extends Controller
{
    public function __construct(
        private readonly TenantPayments $payments,
        private readonly CurrentTenant $current,
    ) {}

    public function index(): Response
    {
        $settings = $this->payments->settings();
        $tz = $this->current->getOrFail()->timezone;

        $orders = Order::query()
            ->with(['customer', 'payments'])
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Order $o): array => [
                'id' => $o->id,
                'number' => $o->number,
                'customer' => $o->customer->name,
                'totalCents' => $o->total_cents,
                'status' => $o->status->value,
                'statusLabel' => $o->status->label(),
                'createdAt' => $o->created_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                'paidAt' => $o->paid_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                'methods' => $o->payments->map(fn (Payment $p): string => $p->method->label().' ('.$p->status->label().')')->unique()->values()->all(),
            ])
            ->all();

        return Inertia::render('Painel/Payments/Index', [
            'account' => [
                'connected' => $settings->isConnected(),
                'canCharge' => $settings->canCharge(),
                'environment' => $settings->environment?->value,
                'environmentLabel' => $settings->environment?->label(),
                'accountName' => $settings->account_name,
                'keyHint' => $settings->asaas_key_hint,
                'validatedAt' => $settings->validated_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                'lastError' => $settings->last_error,
                'lastErrorAt' => $settings->last_error_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                'pixEnabled' => $settings->exists ? $settings->pix_enabled : true,
                'cardEnabled' => $settings->exists ? $settings->card_enabled : true,
                'foreignPayers' => $settings->exists && $settings->foreign_payers,
                'discreetBilling' => $settings->exists ? $settings->discreet_billing : true,
                'billingLabel' => $settings->billing_label ?? '',
                'defaultBillingLabel' => TenantPaymentSettings::DEFAULT_BILLING_LABEL,
            ],
            'orders' => $orders,
            'openOrders' => Order::query()->where('status', OrderStatus::Open)->count(),
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'api_key' => ['required', 'string', 'min:20', 'max:300'],
        ], [], ['api_key' => 'chave de API']);

        try {
            $settings = $this->payments->connect($data['api_key'], (string) $request->user()?->email);
        } catch (AsaasException $e) {
            return back()->withErrors(['api_key' => $e->getMessage()]);
        }

        return back()->with('success', sprintf(
            'Conta Asaas conectada (%s). O aviso de pagamento já foi configurado na sua conta.',
            $settings->environment?->label(),
        ));
    }

    public function methods(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pix_enabled' => ['required', 'boolean'],
            'card_enabled' => ['required', 'boolean'],
            'foreign_payers' => ['sometimes', 'boolean'],
        ]);

        $this->payments->updateMethods([
            'pix_enabled' => (bool) $data['pix_enabled'],
            'card_enabled' => (bool) $data['card_enabled'],
            'foreign_payers' => (bool) ($data['foreign_payers'] ?? false),
        ]);

        return back()->with('success', 'Formas de pagamento salvas.');
    }

    /** Cobrança discreta: o que o cliente vê no Pix e na fatura. */
    public function discretion(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'discreet_billing' => ['required', 'boolean'],
            'billing_label' => ['nullable', 'string', 'max:40', 'regex:/^[\pL\pN .,&\-]*$/u'],
        ], [], ['billing_label' => 'texto da cobrança']);

        $this->payments->updateDiscretion(
            (bool) $data['discreet_billing'],
            filled($data['billing_label'] ?? null) ? trim((string) $data['billing_label']) : null,
        );

        return back()->with('success', 'Cobrança discreta salva.');
    }

    public function disconnect(): RedirectResponse
    {
        $this->payments->disconnect();

        return back()->with('success', 'Conta Asaas desconectada. O site deixa de cobrar online.');
    }
}
