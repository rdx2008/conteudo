<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Platform\Audit;
use App\Domains\Privacy\CustomerPrivacy;
use App\Domains\Scheduling\Wallet;
use App\Enums\WalletEntryType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\WalletEntry;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fichas de clientes (escopo T4): dados, histórico, carteira e bloqueio.
 */
final class CustomerController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly Wallet $wallet,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('busca', ''));

        $customers = Customer::query()
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $digits = preg_replace('/\D/', '', $search);

                $q->where(function ($q) use ($like, $digits): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhere('email', 'like', $like);

                    if ($digits !== '' && $digits !== null) {
                        $q->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->withCount('bookings')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Customer $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'email' => $c->email,
                'phone' => $c->phone,
                'isBlocked' => $c->is_blocked,
                'bookingsCount' => $c->bookings_count,
            ]);

        return Inertia::render('Painel/Customers/Index', [
            'customers' => $customers,
            'filters' => ['busca' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = Customer::query()->create($this->validated($request));

        return to_route('painel.customers.show', $customer)->with('success', 'Cliente cadastrado.');
    }

    public function show(Customer $customer): Response
    {
        $tz = $this->current->getOrFail()->timezone;

        $bookings = $customer->bookings()
            ->with(['customer', 'service'])
            ->orderByDesc('starts_at')
            ->limit(50)
            ->get()
            ->map(fn (Booking $b): array => BookingPresenter::summary($b, $tz))
            ->all();

        $entries = WalletEntry::query()
            ->where('customer_id', $customer->id)
            ->with('lot')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (WalletEntry $e): array => [
                'id' => $e->id,
                'at' => $e->created_at->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                'type' => $e->type->label(),
                'minutes' => $e->minutes,
                'note' => $e->note,
                'bookingId' => $e->booking_id,
                'expiresAt' => $e->lot->expires_at?->copy()->setTimezone($tz)->format('d/m/Y'),
            ])
            ->all();

        return Inertia::render('Painel/Customers/Show', [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'notes' => $customer->notes,
                'isBlocked' => $customer->is_blocked,
                'blockReason' => $customer->block_reason,
                'isAnonymized' => $customer->isAnonymized(),
                'whatsappConsentAt' => $customer->whatsapp_consent_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                'whatsappConsentSource' => $customer->whatsapp_consent_source,
                'whatsappOptOutAt' => $customer->whatsapp_opt_out_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
            ],
            'balanceMinutes' => $this->wallet->balance($customer),
            'bookings' => $bookings,
            'entries' => $entries,
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validated($request, $customer));

        return back()->with('success', 'Dados salvos.');
    }

    /**
     * Ajuste manual de crédito com motivo obrigatório. Positivo cria um
     * lote novo (com validade opcional); negativo debita dos lotes.
     */
    public function adjustCredit(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'not_in:0', 'between:-60000,60000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $actor = $request->user()?->id;
        $minutes = (int) $data['minutes'];

        if ($minutes > 0) {
            $this->wallet->grant(
                customer: $customer,
                minutes: $minutes,
                expiresAt: isset($data['expires_in_days']) ? CarbonImmutable::now()->addDays((int) $data['expires_in_days']) : null,
                sourceType: 'manual',
                type: WalletEntryType::Adjust,
                note: $data['reason'],
                actorId: $actor,
            );
        } else {
            $this->wallet->debit($customer, -$minutes, WalletEntryType::Adjust, note: $data['reason'], actorId: $actor);
        }

        return back()->with('success', 'Saldo ajustado.');
    }

    public function block(Request $request, Customer $customer): RedirectResponse
    {
        if ($customer->is_blocked) {
            $customer->update(['is_blocked' => false, 'block_reason' => null]);
            app(Audit::class)->record('customer.unblocked', $customer);

            return back()->with('success', 'Cliente desbloqueado.');
        }

        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $customer->update(['is_blocked' => true, 'block_reason' => $data['reason']]);
        app(Audit::class)->record('customer.blocked', $customer, after: ['motivo' => $data['reason']]);

        return back()->with('success', 'Cliente bloqueado para novos agendamentos.');
    }

    /** LGPD: tudo o que existe sobre a cliente, em JSON. */
    public function exportData(Customer $customer, CustomerPrivacy $privacy): JsonResponse
    {
        $data = $privacy->export($customer, 'profissional');

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="dados-cliente-'.$customer->id.'.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** LGPD: exclui, ou anonimiza quando há histórico financeiro. */
    public function destroy(Request $request, Customer $customer, CustomerPrivacy $privacy): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);

        $result = $privacy->erase($customer, 'profissional');

        return to_route('painel.customers.index')->with('success', $result === 'deleted'
            ? 'Cliente excluída.'
            : 'Dados pessoais removidos. Agendamentos e pagamentos ficam no histórico, sem nome nem contato.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Customer $customer = null): array
    {
        $tenantId = $this->current->id();

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'nullable', 'email', 'max:190',
                Rule::unique('tenant_customers', 'email')
                    ->where('tenant_id', $tenantId)
                    ->ignore($customer?->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'email.unique' => 'Já existe um cliente com este e-mail.',
        ]);
    }
}
