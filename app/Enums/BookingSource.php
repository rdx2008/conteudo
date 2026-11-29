<?php

namespace App\Enums;

enum BookingSource: string
{
    /** Criado pela profissional no painel. */
    case Panel = 'panel';

    /** Criado pelo cliente no site público. */
    case Site = 'site';

    public function label(): string
    {
        return match ($this) {
            self::Panel => 'Painel',
            self::Site => 'Site',
        };
    }
}
