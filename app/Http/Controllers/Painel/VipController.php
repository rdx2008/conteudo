<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Monetization\VipMemberships;
use App\Enums\VipStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Service;
use App\Models\VipPlan;
use App\Models\VipSubscription;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Planos VIP (escopo T10): planos, assinantes, concessão e cancelamento.
 */
final class VipController extends Controller
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function index(): Response
    {
        $tz = $this->current->getOrFail()->timezone;

        return Inertia::render('Painel/Vip/Index', [
            'plans' => VipPlan::query()
                ->orderByDesc('is_active')
                ->orderBy('price_cents')
                ->get()
                ->map(fn (VipPlan $p): array => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'description' => $p->description,
                    'priceCents' => $p->price_cents,
                    'periodDays' => $p->period_days,
                    'vaultAccess' => $p->vault_access,
                    'credits' => $p->credits,
                    'creditValidityDays' => $p->credit_validity_days,
                    'serviceIds' => $p->service_ids ?? [],
                    'isActive' => $p->is_active,
                    'activeMembers' => VipSubscription::query()->where('vip_plan_id', $p->id)->current()->count(),
                ])
                ->all(),
            'subscriptions' => VipSubscription::query()
                ->with(['plan', 'customer'])
                ->latest('id')
                ->limit(50)
                ->get()
                ->map(fn (VipSubscription $s): array => [
                    'id' => $s->id,
                    'customer' => $s->customer->name,
                    'customerId' => $s->customer_id,
                    'plan' => $s->plan->name,
                    'status' => $s->status->value,
                    'statusLabel' => $s->status->label(),
                    'tone' => $s->status->tone(),
                    'origin' => $s->order_id !== null ? 'Compra' : 'Concedido',
                    'startedAt' => $s->started_at->copy()->setTimezone($tz)->format('d/m/Y'),
                    'expiresAt' => $s->expires_at->copy()->setTimezone($tz)->format('d/m/Y'),
                    'canCancel' => $s->status === VipStatus::Active,
                ])
                ->all(),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::query()->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'shopUrl' => $this->current->getOrFail()->url('/vip'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        VipPlan::query()->create($this->validated($request));

        return back()->with('success', 'Plano VIP criado.');
    }

    public function update(Request $request, VipPlan $plan): RedirectResponse
    {
        $plan->update($this->validated($request));

        return back()->with('success', 'Plano VIP salvo.');
    }

    public function destroy(VipPlan $plan): RedirectResponse
    {
        if (VipSubscription::query()->where('vip_plan_id', $plan->id)->exists()) {
            return back()->with('error', 'Este plano já tem assinantes. Desative em vez de excluir.');
        }

        $plan->delete();

        return back()->with('success', 'Plano VIP excluído.');
    }

    public function grant(Request $request, VipMemberships $memberships): RedirectResponse
    {
        $tenantId = $this->current->getOrFail()->id;

        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('tenant_customers', 'id')->where('tenant_id', $tenantId)],
            'vip_plan_id' => ['required', 'integer', Rule::exists('vip_plans', 'id')->where('tenant_id', $tenantId)],
        ], [], ['customer_id' => 'cliente', 'vip_plan_id' => 'plano']);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        $plan = VipPlan::query()->findOrFail($request->integer('vip_plan_id'));

        $memberships->subscribe($customer, $plan, actorId: $request->user()?->id);

        return back()->with('success', sprintf('VIP %s liberado para %s.', $plan->name, $customer->name));
    }

    public function cancel(VipSubscription $subscription, VipMemberships $memberships): RedirectResponse
    {
        $memberships->cancel($subscription);

        return back()->with('success', 'Assinatura cancelada. O acesso VIP termina agora; os créditos já concedidos continuam na carteira.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $tenantId = $this->current->getOrFail()->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'period_days' => ['required', 'integer', 'min:1', 'max:730'],
            'vault_access' => ['boolean'],
            'credits' => ['required', 'integer', 'min:0', 'max:500'],
            'credit_validity_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'service_ids' => ['array'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('tenant_id', $tenantId)],
            'is_active' => ['boolean'],
        ], [], ['price' => 'preço', 'period_days' => 'período', 'credits' => 'créditos', 'credit_validity_days' => 'validade dos créditos']);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price_cents' => (int) round(((float) $data['price']) * 100),
            'period_days' => (int) $data['period_days'],
            'vault_access' => (bool) ($data['vault_access'] ?? true),
            'credits' => (int) $data['credits'],
            'credit_validity_days' => (int) $data['credit_validity_days'],
            'service_ids' => ($data['service_ids'] ?? []) === [] ? null : array_values(array_map('intval', $data['service_ids'])),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
