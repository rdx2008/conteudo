<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Monetization\PackageSales;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Package;
use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pacotes de crédito (escopo T8): cadastro, vendas e concessão manual.
 */
final class PackageController extends Controller
{
    public function index(CurrentTenant $current): Response
    {
        $tz = $current->getOrFail()->timezone;

        return Inertia::render('Painel/Packages/Index', [
            'packages' => Package::query()
                ->withCount('sales')
                ->orderByDesc('is_active')
                ->orderBy('price_cents')
                ->get()
                ->map(fn (Package $p): array => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'description' => $p->description,
                    'credits' => $p->credits,
                    'priceCents' => $p->price_cents,
                    'validityDays' => $p->validity_days,
                    'serviceIds' => $p->service_ids ?? [],
                    'isActive' => $p->is_active,
                    'sales' => $p->getAttribute('sales_count'),
                ])
                ->all(),
            'sales' => CustomerPackage::query()
                ->with(['package', 'customer'])
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (CustomerPackage $s): array => [
                    'id' => $s->id,
                    'customer' => $s->customer->name,
                    'customerId' => $s->customer_id,
                    'package' => $s->package->name,
                    'credits' => $s->credits,
                    'origin' => $s->order_id !== null ? 'Compra' : 'Concedido',
                    'createdAt' => $s->created_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                    'expiresAt' => $s->expires_at?->copy()->setTimezone($tz)->format('d/m/Y'),
                ])
                ->all(),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::query()->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'shopUrl' => $current->getOrFail()->url('/pacotes'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Package::query()->create($this->validated($request));

        return back()->with('success', 'Pacote criado.');
    }

    public function update(Request $request, Package $package): RedirectResponse
    {
        $package->update($this->validated($request));

        return back()->with('success', 'Pacote salvo.');
    }

    /** Pacote já vendido não é apagado: some da vitrine ao desativar. */
    public function destroy(Package $package): RedirectResponse
    {
        if (CustomerPackage::query()->where('package_id', $package->id)->exists()) {
            return back()->with('error', 'Este pacote já foi vendido. Desative em vez de excluir.');
        }

        $package->delete();

        return back()->with('success', 'Pacote excluído.');
    }

    public function grant(Request $request, PackageSales $sales): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('tenant_customers', 'id')->where('tenant_id', $this->tenantId())],
            'package_id' => ['required', 'integer', Rule::exists('packages', 'id')->where('tenant_id', $this->tenantId())],
        ], [], ['customer_id' => 'cliente', 'package_id' => 'pacote']);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        $package = Package::query()->findOrFail($request->integer('package_id'));

        $sales->grant($customer, $package, actorId: $request->user()?->id);

        return back()->with('success', sprintf('%d crédito(s) concedidos a %s.', $package->credits, $customer->name));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'credits' => ['required', 'integer', 'min:1', 'max:500'],
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'validity_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'service_ids' => ['array'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('tenant_id', $this->tenantId())],
            'is_active' => ['boolean'],
        ], [], ['credits' => 'créditos', 'price' => 'preço', 'validity_days' => 'validade']);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'credits' => (int) $data['credits'],
            'price_cents' => (int) round(((float) $data['price']) * 100),
            'validity_days' => (int) $data['validity_days'],
            'service_ids' => ($data['service_ids'] ?? []) === [] ? null : array_values(array_map('intval', $data['service_ids'])),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    private function tenantId(): int
    {
        return app(CurrentTenant::class)->getOrFail()->id;
    }
}
