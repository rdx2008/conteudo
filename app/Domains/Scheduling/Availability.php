<?php

namespace App\Domains\Scheduling;

use App\Models\Booking;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TimeBlock;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Calcula os horários livres de um dia, no fuso da profissional.
 *
 * Um horário é livre quando:
 * - cabe inteiro numa faixa de atendimento do dia da semana;
 * - não cruza bloqueio nem agendamento ativo (com o buffer entre eles);
 * - respeita a antecedência mínima e o limite de dias à frente.
 *
 * Os horários devolvidos estão em UTC, prontos para gravar.
 */
final class Availability
{
    public function __construct(private readonly Tenant $tenant) {}

    public static function for(Tenant $tenant): self
    {
        return new self($tenant);
    }

    /**
     * @param  string  $date  Data local no formato Y-m-d.
     * @return list<CarbonImmutable> Inícios em UTC.
     */
    public function slots(Service $service, string $date, ?int $ignoreBookingId = null): array
    {
        $settings = SchedulingSettings::for($this->tenant);
        $tz = $this->tenant->timezone;

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz);

        if ($day === null) {
            return [];
        }

        $today = CarbonImmutable::now($tz)->startOfDay();

        if ($day->lt($today) || $day->gt($today->addDays($settings->maxAdvanceDays()))) {
            return [];
        }

        $blocks = TimeBlock::query()->whereDate('date', $day->toDateString())->get();

        if ($blocks->contains(fn (TimeBlock $b): bool => $b->isFullDay())) {
            return [];
        }

        $duration = $service->duration_minutes;
        $interval = $settings->slotInterval();
        $earliest = CarbonImmutable::now()->addHours($settings->minNoticeHours());
        $busy = $this->busyIntervals($day, $blocks->all(), $ignoreBookingId, $settings->buffer());

        $slots = [];

        foreach ($this->windows($day) as [$windowStart, $windowEnd]) {
            for ($start = $windowStart; $start->addMinutes($duration)->lte($windowEnd); $start = $start->addMinutes($interval)) {
                $end = $start->addMinutes($duration);

                if ($start->lt($earliest)) {
                    continue;
                }

                if ($this->overlapsAny($start, $end, $busy)) {
                    continue;
                }

                $slots[] = $start->utc();
            }
        }

        return $slots;
    }

    /** O horário exato está entre os livres? */
    public function isAvailable(Service $service, CarbonInterface $start, ?int $ignoreBookingId = null): bool
    {
        $local = CarbonImmutable::instance($start)->setTimezone($this->tenant->timezone);

        foreach ($this->slots($service, $local->toDateString(), $ignoreBookingId) as $slot) {
            if ($slot->equalTo($start)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cruza algum agendamento ativo, considerando o buffer? Usado também
     * quando a profissional agenda fora do expediente: horário fora da
     * grade é permitido no painel, sobreposição nunca.
     */
    public function hasConflict(CarbonInterface $start, CarbonInterface $end, ?int $ignoreBookingId = null): bool
    {
        $buffer = SchedulingSettings::for($this->tenant)->buffer();

        return Booking::query()
            ->overlapping(
                CarbonImmutable::instance($start)->subMinutes($buffer),
                CarbonImmutable::instance($end)->addMinutes($buffer),
            )
            ->when($ignoreBookingId !== null, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->exists();
    }

    /**
     * Faixas de atendimento do dia, em hora local.
     *
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function windows(CarbonImmutable $day): array
    {
        return WorkingHour::query()
            ->where('weekday', $day->dayOfWeek)
            ->where('is_active', true)
            ->whereNull('staff_id')
            ->orderBy('start_time')
            ->get()
            ->map(fn (WorkingHour $h): array => [
                $day->setTimeFromTimeString($h->start_time),
                $day->setTimeFromTimeString($h->end_time),
            ])
            ->filter(fn (array $w): bool => $w[1]->gt($w[0]))
            ->values()
            ->all();
    }

    /**
     * Intervalos ocupados do dia: agendamentos ativos (expandidos pelo
     * buffer) e bloqueios parciais.
     *
     * @param  array<int, TimeBlock>  $blocks
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function busyIntervals(CarbonImmutable $day, array $blocks, ?int $ignoreBookingId, int $buffer): array
    {
        $busy = [];

        $bookings = Booking::query()
            ->overlapping($day->subMinutes($buffer)->utc(), $day->endOfDay()->addMinutes($buffer)->utc())
            ->when($ignoreBookingId !== null, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->get(['starts_at', 'ends_at']);

        foreach ($bookings as $booking) {
            $busy[] = [
                CarbonImmutable::instance($booking->starts_at)->subMinutes($buffer),
                CarbonImmutable::instance($booking->ends_at)->addMinutes($buffer),
            ];
        }

        foreach ($blocks as $block) {
            if ($block->start_time !== null && $block->end_time !== null) {
                $busy[] = [
                    $day->setTimeFromTimeString($block->start_time),
                    $day->setTimeFromTimeString($block->end_time),
                ];
            }
        }

        return $busy;
    }

    /** @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $intervals */
    private function overlapsAny(CarbonImmutable $start, CarbonImmutable $end, array $intervals): bool
    {
        foreach ($intervals as [$busyStart, $busyEnd]) {
            if ($start->lt($busyEnd) && $end->gt($busyStart)) {
                return true;
            }
        }

        return false;
    }
}
