<?php

namespace App\Support;

/**
 * CPF: só dígitos e verificação dos dois dígitos verificadores.
 * O Asaas exige CPF/CNPJ do cliente para criar cobrança.
 */
final class Cpf
{
    public static function digits(?string $value): string
    {
        return (string) preg_replace('/\D/', '', (string) $value);
    }

    public static function isValid(?string $value): bool
    {
        $cpf = self::digits($value);

        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;

            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $cpf[$i] * ($t + 1 - $i);
            }

            $digit = ((10 * $sum) % 11) % 10;

            if ((int) $cpf[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }

    public static function mask(string $cpf): string
    {
        $d = self::digits($cpf);

        return strlen($d) === 11 ? '***.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-**' : '';
    }
}
