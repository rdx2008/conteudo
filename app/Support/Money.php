<?php

namespace App\Support;

final class Money
{
    /** 15000 → "R$ 150,00" */
    public static function brl(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }

    /** 90 → "1h30", 60 → "1h", 45 → "45 min" */
    public static function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }

        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $m === 0 ? $h.'h' : sprintf('%dh%02d', $h, $m);
    }
}
