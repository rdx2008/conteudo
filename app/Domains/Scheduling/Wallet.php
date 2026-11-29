<?php

namespace App\Domains\Scheduling;

use App\Enums\WalletEntryType;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\WalletEntry;
use App\Models\WalletLot;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Carteira de créditos do cliente (escopo T7). 1 crédito = 60 minutos.
 *
 * Regras:
 * - Todo lançamento pertence a um lote. Saldo do lote = soma dos lançamentos.
 * - Saldo disponível = soma dos lotes ainda válidos.
 * - Débitos usam primeiro o lote que vence antes.
 * - Reserva de agendamento: reserve (−). Ao encerrar, a reserva volta
 *   ao lote (release +) e o que foi usado sai como consume (−). Assim o
 *   extrato mostra exatamente o que aconteceu.
 */
final class Wallet
{
    public const KIND_HOURS = 'hours';

    /** Minutos de vídeo chamada (escopo T12): carteira separada das horas. */
    public const KIND_VIDEO = 'video';

    /**
     * Saldo em minutos. Com $serviceId, só os lotes que valem para o
     * serviço (crédito de pacote ou VIP pode ser restrito a alguns).
     */
    public function balance(Customer $customer, string $kind = self::KIND_HOURS, ?int $serviceId = null): int
    {
        return (int) WalletEntry::query()
            ->where('wallet_entries.customer_id', $customer->id)
            ->where('wallet_entries.kind', $kind)
            ->whereHas('lot', function ($q) use ($serviceId): void {
                $q->where(fn ($q) => $q
                    ->whereNull('expires_at')
                    ->orWhere('expires_at', '>', CarbonImmutable::now()->utc()));
                $this->forService($q, $serviceId);
            })
            ->sum('minutes');
    }

    /**
     * Entrada de crédito num lote novo.
     *
     * @param  list<int>|null  $serviceIds  serviços em que o lote vale (null = todos)
     */
    public function grant(
        Customer $customer,
        int $minutes,
        ?CarbonInterface $expiresAt,
        string $sourceType,
        WalletEntryType $type = WalletEntryType::Credit,
        ?string $note = null,
        ?int $actorId = null,
        ?int $sourceId = null,
        ?int $bookingId = null,
        ?array $serviceIds = null,
        string $kind = self::KIND_HOURS,
    ): WalletLot {
        if ($minutes <= 0) {
            throw new SchedulingException('A quantidade de minutos precisa ser positiva.');
        }

        return DB::transaction(function () use ($customer, $minutes, $expiresAt, $sourceType, $type, $note, $actorId, $sourceId, $bookingId, $serviceIds, $kind): WalletLot {
            $lot = WalletLot::query()->create([
                'customer_id' => $customer->id,
                'kind' => $kind,
                'minutes' => $minutes,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'service_ids' => $serviceIds === null || $serviceIds === [] ? null : array_map('intval', $serviceIds),
                'expires_at' => $expiresAt === null ? null : CarbonImmutable::instance($expiresAt)->utc(),
            ]);

            $this->entry($lot, $type, $minutes, $bookingId, $note, $actorId);

            return $lot;
        });
    }

    /**
     * Débito distribuído pelos lotes, do que vence antes ao que vence depois.
     *
     * @throws SchedulingException saldo insuficiente
     */
    public function debit(
        Customer $customer,
        int $minutes,
        WalletEntryType $type,
        ?int $bookingId = null,
        ?string $note = null,
        ?int $actorId = null,
        ?int $serviceId = null,
        string $kind = self::KIND_HOURS,
    ): void {
        if ($minutes <= 0) {
            throw new SchedulingException('A quantidade de minutos precisa ser positiva.');
        }

        DB::transaction(function () use ($customer, $minutes, $type, $bookingId, $note, $actorId, $serviceId, $kind): void {
            // Serializa débitos do mesmo cliente.
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            if ($this->balance($customer, $kind, $serviceId) < $minutes) {
                throw new SchedulingException($kind === self::KIND_VIDEO
                    ? 'Saldo de minutos de vídeo insuficiente.'
                    : 'Saldo de créditos insuficiente.');
            }

            $left = $minutes;

            foreach ($this->availableLots($customer, $serviceId, $kind) as $lot) {
                $take = min($left, (int) $lot->remaining_minutes);

                if ($take <= 0) {
                    continue;
                }

                $this->entry($lot, $type, -$take, $bookingId, $note, $actorId);
                $left -= $take;

                if ($left === 0) {
                    break;
                }
            }
        });
    }

    /** Separa minutos para um agendamento (de vídeo, na carteira de minutos). */
    public function reserve(Booking $booking, int $minutes, ?int $actorId = null): void
    {
        $kind = $booking->service->is_video ? self::KIND_VIDEO : self::KIND_HOURS;

        $this->debit($booking->customer, $minutes, WalletEntryType::Reserve, $booking->id, 'Reserva do agendamento #'.$booking->id, $actorId, $booking->service_id, $kind);
    }

    /**
     * Encerra a reserva do agendamento: consome $consumeMinutes e devolve
     * o restante aos lotes de origem.
     */
    public function settleReservation(Booking $booking, int $consumeMinutes, string $note, ?int $actorId = null): void
    {
        DB::transaction(function () use ($booking, $consumeMinutes, $note, $actorId): void {
            $left = max(0, $consumeMinutes);

            foreach ($this->outstandingReservation($booking) as $lotId => $outstanding) {
                $lot = WalletLot::query()->findOrFail($lotId);
                $this->entry($lot, WalletEntryType::Release, $outstanding, $booking->id, $note, $actorId);

                $consume = min($left, $outstanding);

                if ($consume > 0) {
                    $this->entry($lot, WalletEntryType::Consume, -$consume, $booking->id, $note, $actorId);
                    $left -= $consume;
                }
            }
        });
    }

    /**
     * Minutos ainda reservados para o agendamento, por lote.
     *
     * @return array<int, int> lot_id => minutos
     */
    public function outstandingReservation(Booking $booking): array
    {
        return WalletEntry::query()
            ->where('booking_id', $booking->id)
            ->whereIn('type', [WalletEntryType::Reserve->value, WalletEntryType::Release->value])
            ->groupBy('lot_id')
            ->selectRaw('lot_id, -SUM(minutes) as outstanding')
            ->orderBy('lot_id')
            ->pluck('outstanding', 'lot_id')
            ->map(fn ($v): int => (int) $v)
            ->filter(fn (int $v): bool => $v > 0)
            ->all();
    }

    /**
     * Zera o saldo dos lotes vencidos. Rodado pelo agendador.
     *
     * @return int quantidade de lotes expirados
     */
    public function expireLots(): int
    {
        $count = 0;

        WalletLot::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', CarbonImmutable::now()->utc())
            ->withSum('entries as remaining_minutes', 'minutes')
            ->get()
            ->each(function (WalletLot $lot) use (&$count): void {
                $remaining = (int) $lot->remaining_minutes;

                if ($remaining > 0) {
                    $this->entry($lot, WalletEntryType::Expire, -$remaining, null, 'Lote vencido', null);
                    $count++;
                }
            });

        return $count;
    }

    /** @return Collection<int, WalletLot> */
    private function availableLots(Customer $customer, ?int $serviceId = null, string $kind = self::KIND_HOURS): Collection
    {
        return WalletLot::query()
            ->where('customer_id', $customer->id)
            ->where('kind', $kind)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', CarbonImmutable::now()->utc()))
            ->where(fn ($q) => $this->forService($q, $serviceId))
            ->withSum('entries as remaining_minutes', 'minutes')
            // Lotes sem validade por último.
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Lotes que valem para o serviço: sem restrição ou com ele na lista.
     *
     * @param  Builder<WalletLot>  $q
     */
    private function forService(Builder $q, ?int $serviceId): void
    {
        if ($serviceId === null) {
            return;
        }

        $q->where(fn ($q) => $q->whereNull('service_ids')->orWhereJsonContains('service_ids', $serviceId));
    }

    private function entry(WalletLot $lot, WalletEntryType $type, int $minutes, ?int $bookingId, ?string $note, ?int $actorId): void
    {
        WalletEntry::query()->create([
            'customer_id' => $lot->customer_id,
            'lot_id' => $lot->id,
            'kind' => $lot->kind,
            'type' => $type,
            'minutes' => $minutes,
            'booking_id' => $bookingId,
            'note' => $note === null ? null : mb_substr($note, 0, 255),
            'actor_id' => $actorId,
        ]);
    }
}
