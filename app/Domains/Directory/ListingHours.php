<?php

namespace App\Domains\Directory;

use App\Models\WorkingHour;
use App\Support\Tenancy\TenantScope;

/**
 * Horários do perfil a partir da agenda da profissional: dias seguidos
 * com o mesmo expediente viram uma linha ("Seg a Sex · 09h às 19h").
 */
final class ListingHours
{
    private const DAYS = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 0 => 'Dom'];

    /** @return list<array{days: string, hours: string}> */
    public static function forTenant(int $tenantId): array
    {
        /** @var array<int, list<string>> $byDay */
        $byDay = [];

        WorkingHour::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->orderBy('start_time')
            ->get()
            ->each(function (WorkingHour $h) use (&$byDay): void {
                $byDay[(int) $h->weekday][] = self::hour((string) $h->start_time).' às '.self::hour((string) $h->end_time);
            });

        if ($byDay === []) {
            return [];
        }

        $rows = [];
        $current = null;

        foreach (self::DAYS as $weekday => $label) {
            $hours = isset($byDay[$weekday]) ? implode(', ', self::merge($byDay[$weekday])) : 'Fechado';

            if ($current !== null && $current['hours'] === $hours) {
                $current['to'] = $label;

                continue;
            }

            if ($current !== null) {
                $rows[] = $current;
            }

            $current = ['from' => $label, 'to' => null, 'hours' => $hours];
        }

        $rows[] = $current;

        return array_values(array_map(fn (array $r): array => [
            'days' => $r['to'] !== null ? $r['from'].' a '.$r['to'] : $r['from'],
            'hours' => $r['hours'],
        ], $rows));
    }

    /**
     * 09h às 12h + 13h às 19h aparece como 09h às 19h: o almoço não
     * interessa a quem procura no diretório.
     *
     * @param  list<string>  $ranges
     * @return list<string>
     */
    private static function merge(array $ranges): array
    {
        if (count($ranges) < 2) {
            return $ranges;
        }

        $first = explode(' às ', $ranges[0])[0];
        $last = explode(' às ', $ranges[count($ranges) - 1])[1] ?? '';

        return [$first.' às '.$last];
    }

    private static function hour(string $time): string
    {
        [$h, $m] = array_pad(explode(':', $time), 2, '00');

        return $m === '00' ? $h.'h' : $h.'h'.$m;
    }
}
