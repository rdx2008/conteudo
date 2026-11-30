<?php

namespace App\Domains\Dashboard;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\DirectoryListing;
use App\Models\LinkPage;
use App\Models\ShortLink;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Números da visão geral do painel: séries para os gráficos, serviços e
 * clientes que mais saem, atividade recente e taxas do atendimento.
 *
 * Os agendamentos dos últimos 12 meses vêm numa consulta só e são
 * agrupados aqui, no fuso da profissional. O volume por profissional é
 * pequeno e isso evita SQL de data diferente entre Postgres e SQLite.
 */
final class DashboardMetrics
{
    private const CANCELLED = ['cancelled', 'rejected', 'expired', 'no_show'];

    private const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    /** @return array<string, mixed> */
    public function build(Tenant $tenant): array
    {
        $tz = $tenant->timezone;
        $now = CarbonImmutable::now($tz);
        $since = $now->startOfMonth()->subMonths(11);

        /** @var Collection<int, Booking> $bookings */
        $bookings = Booking::query()
            ->with(['customer:id,name', 'service:id,name'])
            ->where('starts_at', '>=', $since->utc())
            ->where('starts_at', '<', $now->endOfMonth()->utc())
            ->get(['id', 'customer_id', 'service_id', 'starts_at', 'status', 'payment_status', 'paid_cents', 'created_at']);

        $local = fn (Booking $b): CarbonImmutable => CarbonImmutable::instance($b->starts_at)->setTimezone($tz);

        return [
            'spark' => $this->sparklines($bookings, $local, $now),
            'trend' => $this->trend($bookings, $local, $now),
            'activity' => [
                'daily' => $this->series($bookings, $local, $this->days($now, 14)),
                'weekly' => $this->series($bookings, $local, $this->weeks($now, 12)),
                'monthly' => $this->series($bookings, $local, $this->months($now, 12)),
            ],
            'revenue' => $this->revenueByMonth($bookings, $local, $now),
            'topServices' => $this->topServices($bookings, $now),
            'topCustomers' => $this->topCustomers($bookings, $now),
            'rates' => $this->rates($bookings, $now),
            'recent' => $this->recent($tz),
            'presence' => $this->presence($tenant),
        ];
    }

    /**
     * Últimos 14 dias, um ponto por dia, para os mini gráficos dos cartões.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  callable(Booking): CarbonImmutable  $local
     * @return array<string, list<int>>
     */
    private function sparklines(Collection $bookings, callable $local, CarbonImmutable $now): array
    {
        $days = $this->days($now, 14);
        $byDay = $bookings->groupBy(fn (Booking $b): string => $local($b)->toDateString());

        $requests = Booking::query()
            ->where('created_at', '>=', $now->subDays(13)->startOfDay()->utc())
            ->get(['created_at'])
            ->countBy(fn (Booking $b): string => CarbonImmutable::instance($b->created_at ?? $now)->setTimezone($now->timezone)->toDateString());

        $pick = fn (callable $fn): array => array_map(fn (array $day): int => $fn($day['key'], $byDay->get($day['key'], collect())), $days);

        return [
            'bookings' => $pick(fn (string $key, Collection $day): int => $day->whereNotIn('status', $this->cancelledEnums())->count()),
            'requests' => $pick(fn (string $key): int => (int) $requests->get($key, 0)),
            'revenue' => $pick(fn (string $key, Collection $day): int => (int) $day->where('payment_status', PaymentStatus::Paid)->sum('paid_cents')),
            'completed' => $pick(fn (string $key, Collection $day): int => $day->where('status', BookingStatus::Completed)->count()),
        ];
    }

    /**
     * Variação do mês corrente contra o mesmo trecho do mês anterior, em %.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  callable(Booking): CarbonImmutable  $local
     * @return array{revenue: int|null, completed: int|null}
     */
    private function trend(Collection $bookings, callable $local, CarbonImmutable $now): array
    {
        $thisStart = $now->startOfMonth();
        $prevStart = $thisStart->subMonth();
        $prevEnd = $prevStart->addDays(min($now->day, $prevStart->daysInMonth) - 1)->endOfDay();

        $current = $bookings->filter(fn (Booking $b): bool => $local($b)->between($thisStart, $now->endOfDay()));
        $previous = $bookings->filter(fn (Booking $b): bool => $local($b)->between($prevStart, $prevEnd));

        $revenue = fn (Collection $c): int => (int) $c->where('payment_status', PaymentStatus::Paid)->whereNotIn('status', $this->cancelledEnums())->sum('paid_cents');
        $completed = fn (Collection $c): int => $c->where('status', BookingStatus::Completed)->count();

        return [
            'revenue' => $this->percent($revenue($current), $revenue($previous)),
            'completed' => $this->percent($completed($current), $completed($previous)),
        ];
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @param  callable(Booking): CarbonImmutable  $local
     * @param  list<array{key: string, label: string, from: CarbonImmutable, to: CarbonImmutable}>  $buckets
     * @return array{labels: list<string>, requests: list<int>, completed: list<int>, cancelled: list<int>}
     */
    private function series(Collection $bookings, callable $local, array $buckets): array
    {
        $out = ['labels' => [], 'requests' => [], 'completed' => [], 'cancelled' => []];

        foreach ($buckets as $bucket) {
            $in = $bookings->filter(fn (Booking $b): bool => $local($b)->between($bucket['from'], $bucket['to']));
            $out['labels'][] = $bucket['label'];
            $out['requests'][] = $in->count();
            $out['completed'][] = $in->where('status', BookingStatus::Completed)->count();
            $out['cancelled'][] = $in->whereIn('status', $this->cancelledEnums())->count();
        }

        return $out;
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @param  callable(Booking): CarbonImmutable  $local
     * @return array{labels: list<string>, values: list<int>}
     */
    private function revenueByMonth(Collection $bookings, callable $local, CarbonImmutable $now): array
    {
        $out = ['labels' => [], 'values' => []];

        foreach ($this->months($now, 12) as $month) {
            $out['labels'][] = $month['label'];
            $out['values'][] = (int) $bookings
                ->filter(fn (Booking $b): bool => $local($b)->between($month['from'], $month['to']))
                ->where('payment_status', PaymentStatus::Paid)
                ->whereNotIn('status', $this->cancelledEnums())
                ->sum('paid_cents');
        }

        return $out;
    }

    /**
     * Serviços mais agendados nos últimos 90 dias.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, array{name: string, count: int, percent: int}>
     */
    private function topServices(Collection $bookings, CarbonImmutable $now): array
    {
        $recent = $this->lastDays($bookings, $now, 90)->whereNotIn('status', $this->cancelledEnums());
        $total = max(1, $recent->count());

        return $recent->groupBy('service_id')
            ->map(fn (Collection $group): array => [
                'name' => (string) $group->first()?->service?->name,
                'count' => $group->count(),
                'percent' => (int) round($group->count() * 100 / $total),
            ])
            ->sortByDesc('count')
            ->take(4)
            ->values()
            ->all();
    }

    /**
     * Clientes com mais atendimentos concluídos nos últimos 90 dias.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, array{id: int, name: string, visits: int}>
     */
    private function topCustomers(Collection $bookings, CarbonImmutable $now): array
    {
        return $this->lastDays($bookings, $now, 90)
            ->where('status', BookingStatus::Completed)
            ->groupBy('customer_id')
            ->map(fn (Collection $group): array => [
                'id' => (int) $group->first()?->customer_id,
                'name' => (string) $group->first()?->customer?->name,
                'visits' => $group->count(),
            ])
            ->sortByDesc('visits')
            ->take(6)
            ->values()
            ->all();
    }

    /**
     * Taxas dos últimos 90 dias, só com atendimentos que já passaram.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array{confirmation: int, attendance: int, cancellation: int, paid: int}
     */
    private function rates(Collection $bookings, CarbonImmutable $now): array
    {
        $recent = $this->lastDays($bookings, $now, 90)->filter(fn (Booking $b): bool => $b->starts_at->lt($now));
        $total = $recent->count();
        $completed = $recent->where('status', BookingStatus::Completed)->count();
        $noShow = $recent->where('status', BookingStatus::NoShow)->count();
        $cancelled = $recent->whereIn('status', $this->cancelledEnums())->count();
        $kept = $total - $cancelled;

        return [
            'confirmation' => $this->share($total - $recent->whereIn('status', [BookingStatus::Rejected, BookingStatus::Expired])->count(), $total),
            'attendance' => $this->share($completed, $completed + $noShow),
            'cancellation' => $this->share($cancelled, $total),
            'paid' => $this->share($recent->where('payment_status', PaymentStatus::Paid)->whereNotIn('status', $this->cancelledEnums())->count(), $kept),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function recent(string $tz): array
    {
        return Booking::query()
            ->with(['customer:id,name', 'service:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (Booking $b): array => [
                'id' => $b->id,
                'customer' => $b->customer->name,
                'service' => $b->service->name,
                'when' => $b->starts_at->copy()->setTimezone($tz)->translatedFormat('D, d/m \à\s H:i'),
                'ago' => $b->created_at->diffForHumans(),
                'statusLabel' => $b->status->label(),
                'tone' => $b->status->tone(),
            ])
            ->all();
    }

    /** @return array{linkVisits: int, linkClicks: int, directoryViews: int, directoryClicks: int} */
    private function presence(Tenant $tenant): array
    {
        $listing = DirectoryListing::query()->first(['views', 'booking_clicks']);

        return [
            'linkVisits' => (int) LinkPage::query()->value('visits'),
            'linkClicks' => (int) ShortLink::query()->where('tenant_id', $tenant->id)->sum('clicks'),
            'directoryViews' => (int) ($listing->views ?? 0),
            'directoryClicks' => (int) ($listing->booking_clicks ?? 0),
        ];
    }

    /** @return list<array{key: string, label: string, from: CarbonImmutable, to: CarbonImmutable}> */
    private function days(CarbonImmutable $now, int $count): array
    {
        $out = [];

        for ($i = $count - 1; $i >= 0; $i--) {
            $day = $now->subDays($i)->startOfDay();
            $out[] = ['key' => $day->toDateString(), 'label' => $day->format('d/m'), 'from' => $day, 'to' => $day->endOfDay()];
        }

        return $out;
    }

    /** @return list<array{key: string, label: string, from: CarbonImmutable, to: CarbonImmutable}> */
    private function weeks(CarbonImmutable $now, int $count): array
    {
        $out = [];

        for ($i = $count - 1; $i >= 0; $i--) {
            $start = $now->subWeeks($i)->startOfWeek();
            $out[] = ['key' => $start->toDateString(), 'label' => $start->format('d/m'), 'from' => $start, 'to' => $start->endOfWeek()];
        }

        return $out;
    }

    /** @return list<array{key: string, label: string, from: CarbonImmutable, to: CarbonImmutable}> */
    private function months(CarbonImmutable $now, int $count): array
    {
        $out = [];

        for ($i = $count - 1; $i >= 0; $i--) {
            $start = $now->startOfMonth()->subMonths($i);
            $out[] = ['key' => $start->format('Y-m'), 'label' => self::MONTHS[$start->month - 1], 'from' => $start, 'to' => $start->endOfMonth()];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return Collection<int, Booking>
     */
    private function lastDays(Collection $bookings, CarbonImmutable $now, int $days): Collection
    {
        $from = $now->subDays($days)->utc();

        return $bookings->filter(fn (Booking $b): bool => $b->starts_at->gte($from));
    }

    /** @return list<BookingStatus> */
    private function cancelledEnums(): array
    {
        return array_map(fn (string $s): BookingStatus => BookingStatus::from($s), self::CANCELLED);
    }

    private function share(int $part, int $total): int
    {
        return $total > 0 ? (int) round($part * 100 / $total) : 0;
    }

    private function percent(int $current, int $previous): ?int
    {
        return $previous > 0 ? (int) round(($current - $previous) * 100 / $previous) : null;
    }
}
