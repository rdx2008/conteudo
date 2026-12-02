<?php

namespace App\Domains\Platform;

use App\Enums\InvoiceStatus;
use App\Enums\TenantStatus;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantAddon;
use Carbon\CarbonImmutable;

/**
 * Números do negócio da agência (Fase 11): receita recorrente, entradas e
 * saídas, conversão do cadastro e receita por mês.
 */
final class Metrics
{
    /** Receita mensal recorrente: mensalidade cheia mais add-ons pagos de quem está ativa ou em atraso. */
    public function mrrCents(): int
    {
        $plans = (int) Tenant::query()
            ->whereIn('tenants.status', [TenantStatus::Active->value, TenantStatus::Overdue->value])
            ->join('plans', 'plans.id', '=', 'tenants.plan_id')
            ->sum('plans.monthly_price_cents');

        return $plans + $this->addonsMrrCents();
    }

    /** Parte da receita recorrente que vem do domínio próprio vendido. */
    public function addonsMrrCents(): int
    {
        return (int) TenantAddon::query()
            ->join('tenants', 'tenants.id', '=', 'tenant_addons.tenant_id')
            ->whereIn('tenants.status', [TenantStatus::Active->value, TenantStatus::Overdue->value])
            ->where('tenant_addons.status', TenantAddon::ACTIVE)
            ->where('tenant_addons.source', 'paid')
            ->whereNull('tenant_addons.canceled_at')
            ->sum('tenant_addons.price_cents');
    }

    public function activeCount(): int
    {
        return Tenant::query()->whereIn('status', [TenantStatus::Active->value, TenantStatus::Overdue->value])->count();
    }

    /** Cadastros recebidos nos últimos N dias. */
    public function signups(int $days = 30): int
    {
        return Tenant::query()->where('created_at', '>=', now()->subDays($days))->count();
    }

    public function canceled(int $days = 30): int
    {
        return Tenant::query()->where('canceled_at', '>=', now()->subDays($days))->count();
    }

    /** Cancelamentos do período sobre quem estava na base (ativas + as que saíram). */
    public function churnPercent(int $days = 30): float
    {
        $canceled = $this->canceled($days);
        $base = $this->activeCount() + $canceled;

        return $base > 0 ? round($canceled / $base * 100, 1) : 0.0;
    }

    /**
     * Dos cadastros dos últimos N dias, quantos pagaram ou foram liberados
     * (ativa, em atraso, suspensa ou com fatura paga).
     *
     * @return array{signups: int, converted: int, percent: float}
     */
    public function conversion(int $days = 90): array
    {
        $signups = Tenant::query()->where('created_at', '>=', now()->subDays($days));
        $total = (clone $signups)->count();

        $converted = (clone $signups)->where(function ($q): void {
            $q->whereIn('status', [TenantStatus::Active->value, TenantStatus::Overdue->value, TenantStatus::Suspended->value])
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('platform_invoices')
                    ->whereColumn('platform_invoices.tenant_id', 'tenants.id')
                    ->where('platform_invoices.status', InvoiceStatus::Paid->value)
                    ->where('platform_invoices.total_cents', '>', 0));
        })->count();

        return ['signups' => $total, 'converted' => $converted, 'percent' => $total > 0 ? round($converted / $total * 100, 1) : 0.0];
    }

    /** Receita de destaques pagos desde o início do mês (ou da data dada). */
    public function boostRevenueCents(?CarbonImmutable $from = null): int
    {
        return (int) PlatformInvoice::query()
            ->where('kind', PlatformInvoice::BOOST)
            ->where('status', InvoiceStatus::Paid->value)
            ->where('paid_at', '>=', $from ?? CarbonImmutable::now()->startOfMonth())
            ->sum('total_cents');
    }

    /** Crédito de indicação que a agência ainda vai abater das mensalidades. */
    public function referralCreditCents(): int
    {
        return (int) Tenant::query()->sum('platform_credit_cents');
    }

    /**
     * Recebido por mês nos últimos N meses, separando mensalidade e destaque.
     *
     * @return array{labels: list<string>, subscription: list<float>, boost: list<float>}
     */
    public function monthlyRevenue(int $months = 6): array
    {
        $labels = [];
        $subscription = [];
        $boost = [];
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);

        for ($i = 0; $i < $months; $i++) {
            $from = $start->addMonths($i);
            $to = $from->endOfMonth();
            $paid = fn (string $kind): float => (int) PlatformInvoice::query()
                ->where('kind', $kind)
                ->where('status', InvoiceStatus::Paid->value)
                ->whereBetween('paid_at', [$from, $to])
                ->sum('total_cents') / 100;

            $labels[] = ucfirst($from->translatedFormat('M/y'));
            $subscription[] = $paid(PlatformInvoice::SUBSCRIPTION);
            $boost[] = $paid(PlatformInvoice::BOOST);
        }

        return ['labels' => $labels, 'subscription' => $subscription, 'boost' => $boost];
    }
}
