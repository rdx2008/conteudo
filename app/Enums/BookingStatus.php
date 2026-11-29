<?php

namespace App\Enums;

/**
 * Estados do agendamento (escopo, seção 8.2).
 *
 * pending_payment ─pago/crédito─▶ pending ─aprovou─▶ confirmed ─atendeu─▶ completed
 *        └─prazo venceu─▶ expired      ├─recusou─▶ rejected   └─faltou─▶ no_show
 *                                      └─propôs─▶ rescheduling_pending ─aceitou─▶ confirmed
 * Qualquer estado ativo ─cancelou─▶ cancelled
 */
enum BookingStatus: string
{
    case PendingPayment = 'pending_payment';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case ReschedulingPending = 'rescheduling_pending';
    case Completed = 'completed';
    case Expired = 'expired';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Aguardando pagamento',
            self::Pending => 'Aguardando aprovação',
            self::Confirmed => 'Confirmado',
            self::ReschedulingPending => 'Novo horário proposto',
            self::Completed => 'Concluído',
            self::Expired => 'Expirado',
            self::Rejected => 'Recusado',
            self::Cancelled => 'Cancelado',
            self::NoShow => 'Não compareceu',
        };
    }

    /** Tom do badge no painel: neutral, warning, success, danger. */
    public function tone(): string
    {
        return match ($this) {
            self::PendingPayment, self::Pending, self::ReschedulingPending => 'warning',
            self::Confirmed, self::Completed => 'success',
            self::Expired => 'neutral',
            self::Rejected, self::Cancelled, self::NoShow => 'danger',
        };
    }

    /** Ocupa o horário na agenda? */
    public function occupiesSlot(): bool
    {
        return in_array($this, self::active(), true);
    }

    public function isFinal(): bool
    {
        return ! $this->occupiesSlot();
    }

    /**
     * Para onde cada estado pode ir. A classe BookingTransitions recusa
     * qualquer caminho fora desta tabela.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Pending, self::Confirmed, self::Expired, self::Cancelled],
            self::Pending => [self::Confirmed, self::Rejected, self::ReschedulingPending, self::Cancelled, self::PendingPayment],
            self::Confirmed => [self::Completed, self::NoShow, self::ReschedulingPending, self::Cancelled],
            self::ReschedulingPending => [self::Confirmed, self::Cancelled],
            self::Completed, self::Expired, self::Rejected, self::Cancelled, self::NoShow => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::PendingPayment, self::Pending, self::Confirmed, self::ReschedulingPending];
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return array_map(fn (self $s): string => $s->value, self::active());
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
