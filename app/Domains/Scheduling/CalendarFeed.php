<?php

namespace App\Domains\Scheduling;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Agenda da profissional no celular: um link secreto (.ics) que ela
 * adiciona no Google Agenda ou no calendário do iPhone. O calendário
 * busca o link de tempos em tempos; gerar um link novo derruba o antigo.
 */
final class CalendarFeed
{
    /** Janela publicada: um mês para trás e seis para frente. */
    private const PAST_DAYS = 30;

    private const FUTURE_DAYS = 180;

    public function enable(Tenant $tenant): string
    {
        $tenant->forceFill(['calendar_token' => Str::random(40)])->save();

        return (string) $tenant->calendar_token;
    }

    public function disable(Tenant $tenant): void
    {
        $tenant->forceFill(['calendar_token' => null])->save();
    }

    public function url(Tenant $tenant): ?string
    {
        return $tenant->calendar_token === null
            ? null
            : route('calendar.feed', ['token' => $tenant->calendar_token]);
    }

    /** Conteúdo do .ics com os atendimentos do tenant atual. */
    public function ics(Tenant $tenant): string
    {
        $now = CarbonImmutable::now()->utc();
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'agenda';

        $bookings = Booking::query()
            ->with(['service:id,name', 'customer:id,name,phone'])
            ->whereIn('status', [...BookingStatus::active(), BookingStatus::Completed])
            ->whereBetween('starts_at', [$now->subDays(self::PAST_DAYS), $now->addDays(self::FUTURE_DAYS)])
            ->orderBy('starts_at')
            ->get();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.config('app.name').'//Agenda//PT-BR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text('Agenda · '.$tenant->name),
            'X-WR-TIMEZONE:'.$tenant->timezone,
            'REFRESH-INTERVAL;VALUE=DURATION:PT15M',
            'X-PUBLISHED-TTL:PT15M',
        ];

        foreach ($bookings as $booking) {
            $customer = $booking->customer;
            $status = $booking->status;
            $description = array_filter([
                'Cliente: '.$customer->name,
                $customer->phone !== null ? 'WhatsApp: '.$customer->phone : null,
                'Situação: '.$status->label(),
                $booking->notes !== null && $booking->notes !== '' ? 'Observações: '.$booking->notes : null,
            ]);

            $lines = [
                ...$lines,
                'BEGIN:VEVENT',
                'UID:booking-'.$booking->id.'@'.$host,
                'DTSTAMP:'.$now->format('Ymd\THis\Z'),
                'DTSTART:'.$booking->starts_at->copy()->utc()->format('Ymd\THis\Z'),
                'DTEND:'.$booking->ends_at->copy()->utc()->format('Ymd\THis\Z'),
                'SUMMARY:'.self::text(($status === BookingStatus::Pending || $status === BookingStatus::PendingPayment ? '[Pendente] ' : '').$booking->service->name.' · '.Str::of($customer->name)->before(' ')),
                'DESCRIPTION:'.self::text(implode("\n", $description)),
                'URL:'.route('painel.agenda.show', ['booking' => $booking->id]),
                'STATUS:'.($status === BookingStatus::Confirmed || $status === BookingStatus::Completed ? 'CONFIRMED' : 'TENTATIVE'),
                'END:VEVENT',
            ];
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** Texto escapado conforme a RFC 5545. */
    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $value);
    }

    /** Linhas de no máximo 75 bytes, continuação começando com espaço. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = [];
        $current = '';

        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > ($out === [] ? 75 : 74)) {
                $out[] = $current;
                $current = '';
            }
            $current .= $char;
        }
        $out[] = $current;

        return implode("\r\n ", $out);
    }
}
