<?php

namespace App\Support;

/**
 * Telefone no formato do WhatsApp: 55 + DDD + número, só dígitos.
 * Mesma regra do legado (MBP_Evolution_API::sanitize_phone).
 */
final class Phone
{
    public static function whatsapp(?string $value): ?string
    {
        $digits = ltrim((string) preg_replace('/\D/', '', (string) $value), '0');

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) <= 11) {
            $digits = '55'.$digits;
        }

        $length = strlen($digits);

        return $length >= 12 && $length <= 13 ? $digits : null;
    }

    /** (11) 98765-4321 para exibir. */
    public static function format(?string $value): string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $value);

        if (str_starts_with($digits, '55') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
        }

        return match (strlen($digits)) {
            11 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 5), substr($digits, 7)),
            10 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 4), substr($digits, 6)),
            default => (string) $value,
        };
    }
}
