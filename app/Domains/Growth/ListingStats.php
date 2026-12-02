<?php

namespace App\Domains\Growth;

use App\Models\Booking;
use App\Models\DirectoryListing;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Desempenho do anúncio no diretório: visitas, cliques no WhatsApp e no
 * Agendar por dia e hora, e quantos agendamentos vieram dele. Robôs e
 * prévias de links não contam.
 */
final class ListingStats
{
    public const VIEWS = 'views';

    public const WHATSAPP = 'whatsapp_clicks';

    public const BOOKING = 'booking_clicks';

    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|curl|wget|python-requests|monitor|uptime/i';

    public function record(DirectoryListing $listing, string $metric, ?string $userAgent = null): void
    {
        if (! in_array($metric, [self::VIEWS, self::WHATSAPP, self::BOOKING], true)) {
            return;
        }

        $agent = $userAgent ?? (string) request()->userAgent();

        // Sem identificação ou com cara de robô: não é visita de cliente.
        if ($agent === '' || preg_match(self::BOTS, $agent) === 1) {
            return;
        }

        $now = CarbonImmutable::now((string) config('platform.default_timezone'));
        $key = ['directory_listing_id' => $listing->id, 'day' => $now->toDateString(), 'hour' => $now->hour];

        $this->bump($key, $metric);
    }

    /**
     * @param  array{directory_listing_id: int, day: string, hour: int}  $key
     */
    private function bump(array $key, string $metric): void
    {
        $touch = fn (): int => DB::table('listing_stats')->where($key)->increment($metric);

        if ($touch() > 0) {
            return;
        }

        try {
            DB::table('listing_stats')->insert($key + [$metric => 1]);
        } catch (UniqueConstraintViolationException) {
            // Outra visita criou a linha no mesmo instante.
            $touch();
        }
    }

    /**
     * @return array{
     *     days: int,
     *     totals: array{views: int, whatsapp: int, booking: int, bookings: int, contacts: int, conversion: float},
     *     labels: list<string>,
     *     views: list<int>,
     *     contacts: list<int>,
     *     hours: list<int>,
     *     peakHour: int|null,
     *     cityAverage: int|null,
     *     cityCount: int
     * }
     */
    public function summary(DirectoryListing $listing, int $days = 30): array
    {
        $days = max(1, min(180, $days));
        $tz = (string) config('platform.default_timezone');
        $to = CarbonImmutable::now($tz)->startOfDay();
        $from = $to->subDays($days - 1);

        $rows = DB::table('listing_stats')
            ->where('directory_listing_id', $listing->id)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->get();

        $byDay = $rows->groupBy(fn ($r): string => (string) $r->day);
        $labels = [];
        $views = [];
        $contacts = [];

        for ($i = 0; $i < $days; $i++) {
            $d = $from->addDays($i);
            $day = $byDay->get($d->toDateString());
            $labels[] = $d->format('d/m');
            $views[] = (int) ($day?->sum('views') ?? 0);
            $contacts[] = (int) (($day?->sum('whatsapp_clicks') ?? 0) + ($day?->sum('booking_clicks') ?? 0));
        }

        $hours = array_fill(0, 24, 0);

        foreach ($rows as $r) {
            $hours[(int) $r->hour] += (int) $r->views;
        }

        $totalViews = array_sum($views);
        $whatsapp = (int) $rows->sum('whatsapp_clicks');
        $bookingClicks = (int) $rows->sum('booking_clicks');

        $bookings = Booking::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $listing->tenant_id)
            ->where('origin', 'diretorio')
            ->where('created_at', '>=', $from->startOfDay())
            ->count();

        $contactsTotal = $whatsapp + $bookingClicks;
        [$cityAverage, $cityCount] = $this->cityAverage($listing, $from, $to);

        return [
            'days' => $days,
            'totals' => [
                'views' => $totalViews,
                'whatsapp' => $whatsapp,
                'booking' => $bookingClicks,
                'bookings' => $bookings,
                'contacts' => $contactsTotal,
                'conversion' => $totalViews > 0 ? round($contactsTotal / $totalViews * 100, 1) : 0.0,
            ],
            'labels' => $labels,
            'views' => $views,
            'contacts' => $contacts,
            'hours' => array_values($hours),
            'peakHour' => $totalViews > 0 ? (int) array_search(max($hours), $hours, true) : null,
            'cityAverage' => $cityAverage,
            'cityCount' => $cityCount,
        ];
    }

    /**
     * Média de visitas por anúncio publicado na mesma cidade, sem
     * identificar ninguém. Some quando há menos de 3 anúncios, para não
     * revelar o desempenho de uma concorrente específica.
     *
     * @return array{0: int|null, 1: int}
     */
    private function cityAverage(DirectoryListing $listing, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($listing->city_id === null) {
            return [null, 0];
        }

        $ids = DirectoryListing::query()->visible()->where('city_id', $listing->city_id)->pluck('id');

        if ($ids->count() < 3) {
            return [null, $ids->count()];
        }

        $sum = (int) DB::table('listing_stats')
            ->whereIn('directory_listing_id', $ids)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->sum('views');

        return [(int) round($sum / $ids->count()), $ids->count()];
    }
}
