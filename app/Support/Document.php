<?php

namespace App\Support;

/**
 * CPF ou CNPJ da profissional. O Asaas exige um dos dois para cobrar.
 */
final class Document
{
    public static function isValid(?string $value): bool
    {
        $digits = Cpf::digits($value);

        return match (strlen($digits)) {
            11 => Cpf::isValid($digits),
            14 => self::isValidCnpj($digits),
            default => false,
        };
    }

    public static function isValidCnpj(string $cnpj): bool
    {
        if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj) === 1) {
            return false;
        }

        foreach ([12, 13] as $length) {
            $weights = $length === 12
                ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]
                : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

            $sum = 0;

            foreach ($weights as $i => $weight) {
                $sum += (int) $cnpj[$i] * $weight;
            }

            $rest = $sum % 11;
            $digit = $rest < 2 ? 0 : 11 - $rest;

            if ((int) $cnpj[$length] !== $digit) {
                return false;
            }
        }

        return true;
    }
}
