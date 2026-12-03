<?php

namespace App\Filament\Widgets;

use App\Domains\Platform\Metrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Negócio da agência (Fase 11): receita recorrente, cancelamentos e
 * conversão do cadastro, abaixo dos números do dia a dia.
 */
class BusinessStats extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected ?string $heading = 'Negócio';

    protected function getStats(): array
    {
        $m = app(Metrics::class);
        $money = fn (int $cents): string => 'R$ '.number_format($cents / 100, 2, ',', '.');
        $conversion = $m->conversion(90);
        $active = $m->activeCount();
        $arpu = $active > 0 ? intdiv($m->mrrCents(), $active) : 0;
        $canceled = $m->canceled(30);

        return [
            Stat::make('Receita recorrente (mês)', $money($m->mrrCents()))
                ->description($active.' profissionais pagantes · média '.$money($arpu)),
            Stat::make('Novas em 30 dias', (string) $m->signups(30))
                ->description('cadastros recebidos'),
            Stat::make('Cancelamentos em 30 dias', (string) $canceled)
                ->description($m->churnPercent(30).'% da base')
                ->color($canceled > 0 ? 'warning' : 'gray'),
            Stat::make('Cadastro virou pagante', $conversion['percent'].'%')
                ->description($conversion['converted'].' de '.$conversion['signups'].' nos últimos 90 dias'),
            Stat::make('Destaques no mês', $money($m->boostRevenueCents()))
                ->description('receita dos anúncios'),
            Stat::make('Crédito de indicação', $money($m->referralCreditCents()))
                ->description('a abater das mensalidades'),
        ];
    }
}
