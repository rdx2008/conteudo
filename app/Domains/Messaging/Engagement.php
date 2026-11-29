<?php

namespace App\Domains\Messaging;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Tenant;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Engajamento (escopo T15): lembrete com confirmação de presença e
 * relatório mensal. Roda no contexto do tenant (CurrentTenant::run).
 */
final class Engagement
{
    public function __construct(private readonly BookingNotifier $notifier) {}

    /**
     * Lembrete N horas antes, uma vez por agendamento confirmado.
     * Agendamento marcado já dentro da janela também recebe (se ainda não começou).
     */
    public function sendReminders(Tenant $tenant, ?CarbonImmutable $now = null): int
    {
        $hours = MessagingSettings::for($tenant)->reminderHours();

        if ($hours === 0 || ! MessagingSettings::for($tenant)->notifyCustomer()) {
            return 0;
        }

        $now ??= CarbonImmutable::now();
        $count = 0;

        Booking::query()
            ->with(['customer', 'service'])
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', $now->utc())
            ->where('starts_at', '<=', $now->utc()->addHours($hours))
            ->orderBy('starts_at')
            ->each(function (Booking $booking) use (&$count, $now): void {
                // Marca antes de enviar: se o envio travar, não repete na próxima rodada.
                $claimed = Booking::query()
                    ->whereKey($booking->id)
                    ->whereNull('reminder_sent_at')
                    ->update(['reminder_sent_at' => $now->utc()]);

                if ($claimed === 1 && $this->notifier->reminder($booking)) {
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Números do mês anterior no fuso da profissional.
     *
     * @return array{mes: string, atendimentos: int, faturamento: string, faltas: int, cancelamentos: int, top_cliente: string}
     */
    public function monthlyStats(Tenant $tenant, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now($tenant->timezone);
        $start = $now->setTimezone($tenant->timezone)->subMonthNoOverflow()->startOfMonth();
        $end = $start->endOfMonth();
        $range = [$start->utc(), $end->utc()];

        $base = fn () => Booking::query()->whereBetween('starts_at', $range);

        $completed = $base()->where('status', BookingStatus::Completed);

        $top = $base()
            ->where('status', BookingStatus::Completed)
            ->select('customer_id', DB::raw('count(*) as total'))
            ->groupBy('customer_id')
            ->orderByDesc('total')
            ->with('customer')
            ->first();

        return [
            'mes' => ucfirst($start->isoFormat('MMMM [de] YYYY')),
            'atendimentos' => (clone $completed)->count(),
            'faturamento' => Money::brl((int) (clone $completed)->sum('price_cents')),
            'faltas' => $base()->where('status', BookingStatus::NoShow)->count(),
            'cancelamentos' => $base()->where('status', BookingStatus::Cancelled)->count(),
            'top_cliente' => $top?->customer !== null
                ? sprintf('%s (%d)', $top->customer->name, (int) $top->getAttribute('total'))
                : '—',
        ];
    }
}
