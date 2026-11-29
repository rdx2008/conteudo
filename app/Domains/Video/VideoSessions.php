<?php

namespace App\Domains\Video;

use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingStatus;
use App\Enums\VideoSessionStatus;
use App\Models\Booking;
use App\Models\VideoSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sessões de vídeo chamada (escopo T12 e seção 8.3), com as regras do
 * legado:
 *
 * - Os minutos são reservados no agendamento; no fim, o consumido sai da
 *   reserva e o resto volta para o cliente.
 * - Cobrança em blocos de 15 minutos fechados.
 * - Sala abre 5 min antes; se em 5 min depois do horário os dois não
 *   entraram, cancela: profissional ausente devolve tudo, cliente ausente
 *   (com a profissional presente) cobra 1 bloco.
 * - Cliente que encerra antes do 1º bloco paga o bloco; a profissional
 *   que encerra cedo não cobra o bloco incompleto.
 * - Sem sinal dos dois por mais de 2 min: encerra cobrando o fechado.
 */
final class VideoSessions
{
    public const BLOCK_MINUTES = 15;

    public const LOBBY_MINUTES = 5;

    public const NETWORK_TOLERANCE_SECONDS = 120;

    public function __construct(
        private readonly Wallet $wallet,
        private readonly BookingService $bookings,
    ) {}

    /** Sessão do agendamento de vídeo, criada junto com ele. */
    public function createFor(Booking $booking): VideoSession
    {
        $booking->loadMissing('service');
        $service = $booking->service;
        $duration = $booking->durationMinutes();

        return VideoSession::query()->firstOrCreate(
            ['booking_id' => $booking->id],
            [
                'customer_id' => $booking->customer_id,
                'room_name' => sprintf('mbp-%d-%d-%s', $booking->tenant_id, $booking->id, Str::lower(Str::random(24))),
                'scheduled_start' => $booking->starts_at,
                'scheduled_duration' => $duration,
                'status' => VideoSessionStatus::Scheduled,
                'minutes_reserved' => $booking->credit_minutes_used,
                'price_per_minute_cents' => $duration > 0 ? intdiv($service->price_cents, $duration) : 0,
            ],
        );
    }

    /** Agendamento mudou (remarcado, cancelado): a sessão acompanha. */
    public function syncWithBooking(Booking $booking): void
    {
        $session = VideoSession::query()->where('booking_id', $booking->id)->first();

        if ($session === null || ! $session->status->isOpen()) {
            return;
        }

        if ($booking->status->isFinal()) {
            // Encerrado pela agenda (cancelado, recusado, concluído à mão):
            // o acerto da carteira já foi feito pelo agendamento.
            $completed = $booking->status === BookingStatus::Completed;
            $session->forceFill([
                'status' => $completed ? VideoSessionStatus::Ended : VideoSessionStatus::Cancelled,
                'ended_at' => CarbonImmutable::now(),
                'minutes_consumed' => $completed ? $session->minutes_reserved : 0,
                'minutes_refunded' => $completed ? 0 : $session->minutes_reserved,
            ])->save();

            return;
        }

        if ($session->status === VideoSessionStatus::Scheduled && ! $session->scheduled_start->equalTo($booking->starts_at)) {
            $session->forceFill(['scheduled_start' => $booking->starts_at, 'pro_joined_at' => null, 'client_joined_at' => null])->save();
        }
    }

    /** A sala está aberta para entrar agora? */
    public function canJoin(VideoSession $session, ?CarbonInterface $now = null): bool
    {
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());

        if (! $session->status->isOpen() || $session->booking->status !== BookingStatus::Confirmed) {
            return false;
        }

        $openAt = CarbonImmutable::instance($session->scheduled_start)->subMinutes(self::LOBBY_MINUTES);
        $closeAt = CarbonImmutable::instance($session->scheduled_start)->addMinutes($session->scheduled_duration + self::LOBBY_MINUTES);

        return $now->betweenIncluded($openAt, $closeAt) || $session->status === VideoSessionStatus::Started;
    }

    public function opensAt(VideoSession $session): CarbonImmutable
    {
        return CarbonImmutable::instance($session->scheduled_start)->subMinutes(self::LOBBY_MINUTES);
    }

    /** @param  'pro'|'client'  $role */
    public function join(VideoSession $session, string $role): VideoSession
    {
        return DB::transaction(function () use ($session, $role): VideoSession {
            $locked = VideoSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now();

            if (! $locked->status->isOpen()) {
                return $locked;
            }

            if ($role === 'pro') {
                $locked->pro_joined_at ??= $now;
                $locked->last_hb_pro = $now;
            } else {
                $locked->client_joined_at ??= $now;
                $locked->last_hb_client = $now;
            }

            if ($locked->started_at === null && $locked->pro_joined_at !== null && $locked->client_joined_at !== null) {
                $locked->started_at = $now;
                $locked->status = VideoSessionStatus::Started;
            }

            $locked->save();

            return $locked;
        });
    }

    /** @param  'pro'|'client'  $role */
    public function heartbeat(VideoSession $session, string $role): VideoSession
    {
        if ($session->status->isOpen()) {
            $session->forceFill([$role === 'pro' ? 'last_hb_pro' : 'last_hb_client' => CarbonImmutable::now()])->save();
        }

        return $this->tick($session);
    }

    /**
     * Regras de tempo: lobby estourado, fim da duração, falta de minutos e
     * abandono. Chamado a cada sinal da sala e pela rotina de 1 em 1 minuto.
     */
    public function tick(VideoSession $session, ?CarbonInterface $now = null): VideoSession
    {
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());

        if ($session->status === VideoSessionStatus::Scheduled) {
            $lobbyEnd = CarbonImmutable::instance($session->scheduled_start)->addMinutes(self::LOBBY_MINUTES);

            if ($now->lte($lobbyEnd)) {
                return $session;
            }

            return $session->pro_joined_at !== null && $session->client_joined_at === null
                ? $this->finish($session, VideoSessionStatus::CancelledNoClient)
                : $this->finish($session, VideoSessionStatus::CancelledNoPro);
        }

        if ($session->status !== VideoSessionStatus::Started) {
            return $session;
        }

        $elapsed = $session->elapsedMinutes($now);

        if ($elapsed >= $session->scheduled_duration) {
            return $this->finish($session, VideoSessionStatus::Ended, $now);
        }

        // Reserva menor que o próximo bloco: encerra cobrando o que já fechou.
        $nextBlock = (intdiv($elapsed, self::BLOCK_MINUTES) + 1) * self::BLOCK_MINUTES;
        if ($this->reservedMinutes($session) < $nextBlock) {
            return $this->finish($session, VideoSessionStatus::EndedNoCredit, $now);
        }

        $lastSignal = max($session->last_hb_pro?->getTimestamp() ?? 0, $session->last_hb_client?->getTimestamp() ?? 0);
        if ($lastSignal > 0 && $now->getTimestamp() - $lastSignal > self::NETWORK_TOLERANCE_SECONDS) {
            return $this->finish($session, VideoSessionStatus::Ended, $now);
        }

        return $session;
    }

    /** @param  'pro'|'client'  $role */
    public function end(VideoSession $session, string $role): VideoSession
    {
        if ($session->status === VideoSessionStatus::Scheduled) {
            // Ninguém começou: quem desiste antes não cobra nada; o
            // agendamento continua até o fim do lobby.
            return $session;
        }

        return $this->finish($session, $role === 'pro' ? VideoSessionStatus::EndedByPro : VideoSessionStatus::EndedByClient);
    }

    /**
     * Minutos cobrados em cada encerramento.
     */
    public function chargeFor(VideoSession $session, VideoSessionStatus $status, ?CarbonInterface $now = null): int
    {
        $elapsed = $session->elapsedMinutes($now);
        $blocks = intdiv($elapsed, self::BLOCK_MINUTES) * self::BLOCK_MINUTES;

        $minutes = match ($status) {
            VideoSessionStatus::CancelledNoPro, VideoSessionStatus::Cancelled => 0,
            VideoSessionStatus::CancelledNoClient => $session->pro_joined_at !== null ? self::BLOCK_MINUTES : 0,
            // Cliente que sai por vontade própria no 1º bloco paga o bloco.
            VideoSessionStatus::EndedByClient => $elapsed > 0 && $elapsed < self::BLOCK_MINUTES ? self::BLOCK_MINUTES : $blocks,
            default => $blocks,
        };

        return min($minutes, $session->scheduled_duration, $this->reservedMinutes($session));
    }

    /**
     * Estado para a tela da sala.
     *
     * @return array<string, mixed>
     */
    public function state(VideoSession $session): array
    {
        $session->refresh();

        return [
            'status' => $session->status->value,
            'statusLabel' => $session->status->label(),
            'ended' => ! $session->status->isOpen(),
            'started' => $session->started_at !== null,
            'startedAt' => $session->started_at?->getTimestamp(),
            'proIn' => $session->pro_joined_at !== null,
            'clientIn' => $session->client_joined_at !== null,
            'elapsedMinutes' => $session->elapsedMinutes(),
            'durationMinutes' => $session->scheduled_duration,
            'chargedSoFar' => $session->status->isOpen() ? $this->chargeFor($session, VideoSessionStatus::Ended) : $session->minutes_consumed,
            'consumed' => $session->minutes_consumed,
            'refunded' => $session->minutes_refunded,
        ];
    }

    private function finish(VideoSession $session, VideoSessionStatus $status, ?CarbonInterface $now = null): VideoSession
    {
        return DB::transaction(function () use ($session, $status, $now): VideoSession {
            $locked = VideoSession::query()->with('booking.service', 'booking.customer')->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isOpen()) {
                return $locked;
            }

            $ended = CarbonImmutable::instance($now ?? CarbonImmutable::now());
            $charge = $this->chargeFor($locked, $status, $ended);
            $reserved = $this->reservedMinutes($locked);

            $locked->forceFill([
                'status' => $status,
                'ended_at' => $ended,
                'minutes_consumed' => $charge,
                'minutes_refunded' => max(0, $reserved - $charge),
            ])->save();

            $bookingStatus = match ($status) {
                VideoSessionStatus::CancelledNoPro, VideoSessionStatus::Cancelled => BookingStatus::Cancelled,
                VideoSessionStatus::CancelledNoClient => $locked->pro_joined_at !== null ? BookingStatus::NoShow : BookingStatus::Cancelled,
                default => BookingStatus::Completed,
            };

            $this->bookings->finishVideo($locked->booking, $bookingStatus, $charge, $status->label());

            return $locked;
        });
    }

    private function reservedMinutes(VideoSession $session): int
    {
        return array_sum($this->wallet->outstandingReservation($session->booking));
    }
}
