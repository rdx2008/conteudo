<?php

namespace App\Filament\Widgets;

use App\Domains\Platform\Metrics;
use Filament\Widgets\ChartWidget;

/** Recebido por mês: mensalidades e destaques (últimos 6 meses). */
class RevenueChart extends ChartWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Recebido por mês (R$)';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $data = app(Metrics::class)->monthlyRevenue(6);

        return [
            'datasets' => [
                ['label' => 'Mensalidades', 'data' => $data['subscription'], 'backgroundColor' => '#d4af37'],
                ['label' => 'Destaques', 'data' => $data['boost'], 'backgroundColor' => '#d9708c'],
            ],
            'labels' => $data['labels'],
        ];
    }
}
