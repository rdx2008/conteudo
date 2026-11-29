<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cupons de cadastro (escopo P5). Desconto vale só na 1ª cobrança. */
enum CouponType: string implements HasLabel
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case Trial = 'trial';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percentual na 1ª cobrança',
            self::Fixed => 'Valor fixo na 1ª cobrança',
            self::Trial => 'Dias grátis (trial)',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
