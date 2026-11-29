<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Enums\TenantStatus;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * KPIs do topo do admin (escopo P12).
 */
class PlatformStats extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected function getStats(): array
    {
        $counts = Tenant::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $count = fn (TenantStatus $s): int => (int) ($counts[$s->value] ?? 0);

        $monthStart = CarbonImmutable::now()->startOfMonth();

        $revenue = (int) PlatformInvoice::query()
            ->where('status', InvoiceStatus::Paid)
            ->where('paid_at', '>=', $monthStart)
            ->sum('total_cents');

        $money = fn (int $cents): string => 'R$ '.number_format($cents / 100, 2, ',', '.');

        return [
            Stat::make('Ativas', (string) $count(TenantStatus::Active))
                ->description($counts->sum().' profissionais no total'),
            Stat::make('Pendentes', (string) $count(TenantStatus::Pending))
                ->description('aguardando a 1ª mensalidade'),
            Stat::make('Inadimplentes', (string) $count(TenantStatus::Overdue))
                ->color($count(TenantStatus::Overdue) > 0 ? 'warning' : 'gray'),
            Stat::make('Suspensas', (string) $count(TenantStatus::Suspended))
                ->color($count(TenantStatus::Suspended) > 0 ? 'danger' : 'gray'),
            Stat::make('Recebido no mês', $money($revenue)),
        ];
    }
}
