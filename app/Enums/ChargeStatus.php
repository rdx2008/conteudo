<?php

namespace App\Enums;

/**
 * Estado de uma cobrança no gateway, já traduzido do vocabulário do Asaas.
 */
enum ChargeStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Canceled = 'canceled';
    case Refunded = 'refunded';

    /** Status de cobrança do Asaas (payment.status) para o nosso. */
    public static function fromAsaas(string $status): self
    {
        return match (strtoupper($status)) {
            'RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH' => self::Paid,
            'OVERDUE' => self::Overdue,
            'REFUNDED', 'REFUND_REQUESTED', 'REFUND_IN_PROGRESS', 'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE' => self::Refunded,
            'DELETED' => self::Canceled,
            default => self::Pending,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Paid => 'Pago',
            self::Overdue => 'Vencido',
            self::Canceled => 'Cancelado',
            self::Refunded => 'Estornado',
        };
    }
}
