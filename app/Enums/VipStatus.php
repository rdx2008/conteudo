<?php

namespace App\Enums;

enum VipStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Replaced = 'replaced';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ativo',
            self::Expired => 'Vencido',
            self::Replaced => 'Trocado de plano',
            self::Canceled => 'Cancelado',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Expired, self::Replaced => 'neutral',
            self::Canceled => 'danger',
        };
    }
}
