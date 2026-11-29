<?php

namespace App\Enums;

enum VaultAccessTier: string
{
    case Free = 'free';
    case Purchase = 'purchase';
    case Vip = 'vip';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Grátis',
            self::Purchase => 'Compra avulsa',
            self::Vip => 'Só para VIP',
        };
    }
}
