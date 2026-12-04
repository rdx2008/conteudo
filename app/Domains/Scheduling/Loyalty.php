<?php

namespace App\Domains\Scheduling;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\LoyaltyStamp;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cartão fidelidade configurável pela profissional: a cada N atendimentos
 * concluídos, a cliente ganha minutos de crédito na carteira (usa no
 * próximo agendamento, como qualquer crédito).
 *
 * Só conta atendimento concluído enquanto a fidelidade está ligada.
 * Desligar não apaga selos: religando, o cartão continua de onde parou.
 */
final class Loyalty
{
    public const SOURCE = 'loyalty';

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly Wallet $wallet,
    ) {}

    /** Atendimento concluído: ganha um selo e, se completou, o presente. */
    public function stamp(Booking $booking): void
    {
        $settings = SchedulingSettings::for($this->current->getOrFail());

        if (! $settings->loyaltyEnabled() || $booking->status !== BookingStatus::Completed) {
            return;
        }

        DB::transaction(function () use ($booking, $settings): void {
            $stamp = LoyaltyStamp::query()->firstOrCreate(
                ['booking_id' => $booking->id],
                ['customer_id' => $booking->customer_id],
            );

            if (! $stamp->wasRecentlyCreated) {
                return;
            }

            $open = LoyaltyStamp::query()
                ->where('customer_id', $booking->customer_id)
                ->whereNull('wallet_lot_id')
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $visits = $settings->loyaltyVisits();

            if ($open->count() < $visits) {
                return;
            }

            $days = $settings->loyaltyRewardValidityDays();
            $lot = $this->wallet->grant(
                customer: $booking->customer,
                minutes: $settings->loyaltyRewardMinutes(),
                expiresAt: $days > 0 ? CarbonImmutable::now()->addDays($days) : null,
                sourceType: self::SOURCE,
                note: sprintf('Cartão fidelidade completo (%d atendimentos)', $visits),
                sourceId: $booking->id,
                bookingId: $booking->id,
            );

            LoyaltyStamp::query()
                ->whereKey($open->take($visits)->pluck('id'))
                ->update(['wallet_lot_id' => $lot->id]);
        });
    }

    /**
     * Cartão para a "Minha conta". Nulo com a fidelidade desligada.
     *
     * @return array{visits: int, stamps: int, rewardMinutes: int, rewards: int}|null
     */
    public function card(Customer $customer): ?array
    {
        $settings = SchedulingSettings::for($this->current->getOrFail());

        if (! $settings->loyaltyEnabled()) {
            return null;
        }

        $visits = $settings->loyaltyVisits();
        $stamps = LoyaltyStamp::query()->where('customer_id', $customer->id)->whereNull('wallet_lot_id')->count();

        return [
            'visits' => $visits,
            // Se a profissional diminuiu o número, o cartão aparece cheio
            // e o presente sai no próximo atendimento.
            'stamps' => min($stamps, $visits),
            'rewardMinutes' => $settings->loyaltyRewardMinutes(),
            'rewards' => LoyaltyStamp::query()->where('customer_id', $customer->id)->whereNotNull('wallet_lot_id')->distinct()->count('wallet_lot_id'),
        ];
    }
}
