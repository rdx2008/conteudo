<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aguardando pagamento',
            self::Paid => 'Pago',
            self::Canceled => 'Cancelado',
        };
    }
}
