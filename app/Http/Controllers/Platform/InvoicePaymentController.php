<?php

namespace App\Http\Controllers\Platform;

use App\Domains\Platform\Billing\PlatformAsaas;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Enums\ChargeStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\PlatformInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * /pagamento/{token}: página da fatura da mensalidade, sem login.
 * Pix na página; cartão na página segura do Asaas da agência.
 */
final class InvoicePaymentController extends Controller
{
    public function __construct(
        private readonly PlatformBilling $billing,
        private readonly PlatformAsaas $asaas,
    ) {}

    public function show(string $token): View
    {
        $invoice = $this->invoice($token);

        return view('platform.invoice', [
            'invoice' => $invoice,
            'tenant' => $invoice->tenant,
            'pix' => $invoice->payments
                ->where('method', PaymentMethod::Pix)
                ->where('status', ChargeStatus::Pending)
                ->sortByDesc('id')
                ->first(),
            'available' => $this->asaas->isConfigured(),
            'panelUrl' => $invoice->tenant->url('/painel'),
        ]);
    }

    public function pay(Request $request, string $token): RedirectResponse
    {
        $invoice = $this->invoice($token);
        $data = $request->validate(['method' => ['required', Rule::enum(PaymentMethod::class)]]);

        $payment = $this->billing->charge($invoice, PaymentMethod::from($data['method']));

        if ($payment->method === PaymentMethod::CreditCard && $payment->invoice_url !== null) {
            return redirect()->away($payment->invoice_url);
        }

        return to_route('platform.invoice.show', ['token' => $invoice->token]);
    }

    public function status(string $token): JsonResponse
    {
        return response()->json(['paid' => $this->invoice($token)->status === InvoiceStatus::Paid]);
    }

    private function invoice(string $token): PlatformInvoice
    {
        return PlatformInvoice::query()
            ->with(['tenant', 'items', 'payments'])
            ->where('token', $token)
            ->firstOrFail();
    }
}
