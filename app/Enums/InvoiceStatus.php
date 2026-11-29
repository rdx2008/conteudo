<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Fatura da mensalidade (escopo, seção 8.4). */
enum InvoiceStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Em aberto',
            self::Overdue => 'Vencida',
            self::Paid => 'Paga',
            self::Canceled => 'Cancelada',
        };
    }

    public function isPayable(): bool
    {
        return $this === self::Open || $this === self::Overdue;
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Overdue => 'danger',
            self::Paid => 'success',
            self::Canceled => 'gray',
        };
    }
}
