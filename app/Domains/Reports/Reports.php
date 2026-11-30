<?php

namespace App\Domains\Reports;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Tenant;
use App\Models\TimeBlock;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Relatórios da profissional (escopo T16): faturamento, ocupação,
 * agendamentos por status e clientes mais frequentes, num período de
 * 7, 30, 60 dias ou personalizado. Também gera os CSV.
 *
 * Faturamento = atendimentos pagos (pela data do atendimento) + vendas
 * pagas de pacotes, VIP, packs e minutos (pela data do pagamento). O
 * pagamento online de um atendimento já conta no atendimento, então o
 * item "booking" do pedido fica de fora para não contar duas vezes.
 */
final class Reports
{
    public const PRESETS = [7, 30, 60];

    public const MAX_DAYS = 366;

    private const LOST = ['cancelled', 'rejected', 'expired', 'no_show'];

    private const SALE_TYPES = [
        'package' => 'Pacote de horas',
        'vip_plan' => 'Plano VIP',
        'vault_item' => 'Pack',
        'video_pack' => 'Minutos de vídeo',
    ];

    /**
     * Período a partir da query: ?dias=7|30|60 ou ?de=AAAA-MM-DD&ate=AAAA-MM-DD.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable, preset: int|null}
     */
    public function period(string $tz, mixed $days, mixed $from, mixed $to): array
    {
        $today = CarbonImmutable::today($tz);

        if (is_string($from) && is_string($to)) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from, $tz) ?: null;
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $to, $tz) ?: null;

            if ($start !== null && $end !== null && $start->lte($end) && $start->diffInDays($end) < self::MAX_DAYS) {
                return ['from' => $start, 'to' => $end, 'preset' => null];
            }
        }

        $preset = in_array((int) $days, self::PRESETS, true) ? (int) $days : 30;

        return ['from' => $today->subDays($preset - 1), 'to' => $today, 'preset' => $preset];
    }

    /** @return array<string, mixed> */
    public function build(Tenant $tenant, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = $tenant->timezone;
        $start = $from->startOfDay();
        $end = $to->endOfDay();

        /** @var Collection<int, Booking> $bookings */
        $bookings = Booking::query()
            ->with(['service:id,name', 'customer:id,name'])
            ->whereBetween('starts_at', [$start->utc(), $end->utc()])
            ->get();

        $lost = array_map(fn (string $s): BookingStatus => BookingStatus::from($s), self::LOST);
        $kept = $bookings->whereNotIn('status', $lost);
        $paidBookings = $kept->where('payment_status', PaymentStatus::Paid);
        $sales = $this->sales($start, $end);

        $bookingRevenue = (int) $paidBookings->sum('paid_cents');
        $salesRevenue = (int) $sales->sum('amount_cents');
        $completed = $bookings->where('status', BookingStatus::Completed);

        $byDay = $this->buckets($start, $end);
        $local = fn (\DateTimeInterface $d): string => CarbonImmutable::instance($d)->setTimezone($tz)->toDateString();

        $revenueSeries = [];
        foreach ($byDay as $bucket) {
            $inBucket = fn (string $date): bool => $date >= $bucket['from'] && $date <= $bucket['to'];
            $revenueSeries[] = (int) $paidBookings->filter(fn (Booking $b): bool => $inBucket($local($b->starts_at)))->sum('paid_cents')
                + (int) $sales->filter(fn (array $s): bool => $inBucket($s['date']))->sum('amount_cents');
        }

        return [
            'kpis' => [
                'revenue' => $bookingRevenue + $salesRevenue,
                'bookingRevenue' => $bookingRevenue,
                'salesRevenue' => $salesRevenue,
                'bookings' => $bookings->count(),
                'completed' => $completed->count(),
                'noShows' => $bookings->where('status', BookingStatus::NoShow)->count(),
                'cancelled' => $bookings->whereIn('status', [BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Expired])->count(),
                'avgTicket' => $completed->count() > 0 ? (int) round((int) $completed->sum('paid_cents') / $completed->count()) : 0,
                'occupancy' => $this->occupancy($kept, $start, $end),
                'newCustomers' => Customer::query()->whereNull('anonymized_at')->whereBetween('created_at', [$start->utc(), $end->utc()])->count(),
            ],
            'revenueSeries' => ['labels' => array_column($byDay, 'label'), 'values' => $revenueSeries],
            'byStatus' => collect(BookingStatus::cases())
                ->map(fn (BookingStatus $s): array => ['label' => $s->label(), 'tone' => $s->tone(), 'count' => $bookings->where('status', $s)->count()])
                ->filter(fn (array $row): bool => $row['count'] > 0)
                ->sortByDesc('count')
                ->values()
                ->all(),
            'byService' => $kept->groupBy('service_id')
                ->map(fn (Collection $g): array => [
                    'name' => (string) $g->first()?->service?->name,
                    'count' => $g->count(),
                    'revenue' => (int) $g->where('payment_status', PaymentStatus::Paid)->sum('paid_cents'),
                ])
                ->sortByDesc('count')
                ->values()
                ->all(),
            'salesByType' => $sales->groupBy('type')
                ->map(fn (Collection $g, string $type): array => ['label' => self::SALE_TYPES[$type] ?? $type, 'count' => $g->count(), 'revenue' => (int) $g->sum('amount_cents')])
                ->sortByDesc('revenue')
                ->values()
                ->all(),
            'topCustomers' => $completed->groupBy('customer_id')
                ->map(fn (Collection $g): array => [
                    'id' => (int) $g->first()?->customer_id,
                    'name' => (string) $g->first()?->customer?->name,
                    'visits' => $g->count(),
                    'spent' => (int) $g->sum('paid_cents'),
                ])
                ->sortByDesc('visits')
                ->take(10)
                ->values()
                ->all(),
        ];
    }

    /**
     * Faturamento do período, uma linha por atendimento pago ou item vendido.
     *
     * @return array<int, array{date: string, type: string, description: string, customer: string, amount_cents: int}>
     */
    public function revenueRows(Tenant $tenant, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->endOfDay();
        $tz = $tenant->timezone;
        $lost = array_map(fn (string $s): BookingStatus => BookingStatus::from($s), self::LOST);

        $rows = Booking::query()
            ->with(['service:id,name', 'customer:id,name'])
            ->whereBetween('starts_at', [$start->utc(), $end->utc()])
            ->where('payment_status', PaymentStatus::Paid)
            ->whereNotIn('status', $lost)
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Booking $b): array => [
                'date' => CarbonImmutable::instance($b->starts_at)->setTimezone($tz)->format('Y-m-d H:i'),
                'type' => 'Atendimento',
                'description' => $b->service->name,
                'customer' => $b->customer->name,
                'amount_cents' => $b->paid_cents,
            ]);

        $sales = $this->sales($start, $end)->map(fn (array $s): array => [
            'date' => $s['datetime'],
            'type' => self::SALE_TYPES[$s['type']] ?? $s['type'],
            'description' => $s['description'],
            'customer' => $s['customer'],
            'amount_cents' => $s['amount_cents'],
        ]);

        return $rows->concat($sales)->sortBy('date')->values()->all();
    }

    /**
     * Ficha resumida de cada cliente para o CSV.
     *
     * @return array<int, array<string, string|int>>
     */
    public function customerRows(Tenant $tenant): array
    {
        $tz = $tenant->timezone;
        $stats = Booking::query()
            ->selectRaw('customer_id, COUNT(*) as visits, SUM(paid_cents) as spent, MAX(starts_at) as last_visit')
            ->where('status', BookingStatus::Completed)
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        return Customer::query()
            ->whereNull('anonymized_at')
            ->orderBy('name')
            ->get()
            ->map(function (Customer $c) use ($stats, $tz): array {
                $s = $stats->get($c->id);
                $last = $s?->getAttribute('last_visit');

                return [
                    'name' => $c->name,
                    'email' => (string) $c->email,
                    'phone' => (string) $c->phone,
                    'created' => $c->created_at?->copy()->setTimezone($tz)->format('Y-m-d') ?? '',
                    'visits' => (int) ($s?->getAttribute('visits') ?? 0),
                    'spent_cents' => (int) ($s?->getAttribute('spent') ?? 0),
                    'last_visit' => $last ? CarbonImmutable::parse((string) $last, 'UTC')->setTimezone($tz)->format('Y-m-d') : '',
                    'whatsapp' => $c->whatsapp_opt_out_at !== null ? 'recusou' : ($c->whatsapp_consent_at !== null ? 'aceitou' : ''),
                    'blocked' => $c->is_blocked ? 'sim' : 'não',
                ];
            })
            ->all();
    }

    /**
     * Itens vendidos (fora atendimentos) em pedidos pagos no período.
     *
     * @return Collection<int, array{type: string, description: string, customer: string, amount_cents: int, date: string, datetime: string}>
     */
    private function sales(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $tz = $start->timezone;

        return OrderItem::query()
            ->with('order.customer:id,name')
            ->where('purchasable_type', '!=', 'booking')
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::Paid)->whereBetween('paid_at', [$start->utc(), $end->utc()]))
            ->get()
            ->map(function (OrderItem $item) use ($tz): array {
                /** @var Order $order */
                $order = $item->order;
                $paidAt = CarbonImmutable::instance($order->paid_at ?? now())->setTimezone($tz);

                return [
                    'type' => $item->purchasable_type,
                    'description' => $item->description,
                    'customer' => $order->customer->name,
                    'amount_cents' => $item->amount_cents * max(1, $item->quantity),
                    'date' => $paidAt->toDateString(),
                    'datetime' => $paidAt->format('Y-m-d H:i'),
                ];
            });
    }

    /**
     * Ocupação: minutos reservados ÷ minutos de atendimento disponíveis
     * (horários de trabalho menos bloqueios), em %.
     *
     * @param  Collection<int, Booking>  $kept
     */
    private function occupancy(Collection $kept, CarbonImmutable $start, CarbonImmutable $end): int
    {
        $hours = WorkingHour::query()->whereNull('staff_id')->where('is_active', true)->get()->groupBy('weekday');
        $blocks = TimeBlock::query()->whereNull('staff_id')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy(fn (TimeBlock $b): string => $b->date->toDateString());

        $available = 0;
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $dayBlocks = $blocks->get($day->toDateString(), collect());

            if ($dayBlocks->contains(fn (TimeBlock $b): bool => $b->start_time === null)) {
                continue; // dia inteiro bloqueado
            }

            foreach ($hours->get($day->dayOfWeek, collect()) as $wh) {
                $whStart = $this->minutes($wh->start_time);
                $whEnd = $this->minutes($wh->end_time);
                $free = $whEnd - $whStart;

                foreach ($dayBlocks as $block) {
                    $overlap = min($whEnd, $this->minutes((string) $block->end_time)) - max($whStart, $this->minutes((string) $block->start_time));
                    $free -= max(0, $overlap);
                }

                $available += max(0, $free);
            }
        }

        $booked = (int) $kept->sum(fn (Booking $b): int => $b->durationMinutes());

        return $available > 0 ? (int) min(100, round($booked * 100 / $available)) : 0;
    }

    /**
     * Um ponto por dia até 62 dias; acima disso, um por semana.
     *
     * @return list<array{from: string, to: string, label: string}>
     */
    private function buckets(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $weekly = $start->diffInDays($end) > 62;
        $out = [];

        for ($day = $start; $day->lte($end); $day = $weekly ? $day->addWeek() : $day->addDay()) {
            $last = $weekly ? $day->addDays(6)->min($end) : $day;
            $out[] = ['from' => $day->toDateString(), 'to' => $last->toDateString(), 'label' => $day->format('d/m')];
        }

        return $out;
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [0, 0]);

        return $h * 60 + $m;
    }
}
