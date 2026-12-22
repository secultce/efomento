<?php

namespace App\Support;

class DocumentNumber
{
    public static function normalize(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        if ($digits === '') {
            return null;
        }

        return in_array(strlen($digits), [11, 14]) ? $digits : null;
    }

    public static function isCpf(?string $value): bool
    {
        return strlen((string) self::normalize($value)) === 11;
    }

    public static function isCnpj(?string $value): bool
    {
        return strlen((string) self::normalize($value)) === 14;
    }

    public static function fromSpreadsheet(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            if ($value < 0 || ! is_finite($value) || floor($value) != $value) {
                return null;
            }

            $digits = sprintf('%.0f', $value);
            if (strlen($digits) === 8) {
                $cpf = '000'.$digits;

                return self::hasValidCpfCheckDigits($cpf) ? $cpf : null;
            }

            $value = match (strlen($digits)) {
                9, 10 => str_pad($digits, 11, '0', STR_PAD_LEFT),
                12, 13 => str_pad($digits, 14, '0', STR_PAD_LEFT),
                default => $digits,
            };
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (! ctype_digit($value)
            && ! preg_match('/^\d{3}[. ]?\d{3}[. ]?\d{3}[- ]?\d{2}$/D', $value)
            && ! preg_match('~^\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}$~D', $value)) {
            return null;
        }

        return self::normalize($value);
    }

    private static function hasValidCpfCheckDigits(string $cpf): bool
    {
        for ($position = 9; $position <= 10; $position++) {
            $sum = 0;
            for ($i = 0; $i < $position; $i++) {
                $sum += (int) $cpf[$i] * ($position + 1 - $i);
            }

            $remainder = $sum % 11;
            $expected = $remainder < 2 ? 0 : 11 - $remainder;
            if ((int) $cpf[$position] !== $expected) {
                return false;
            }
        }

        return true;
    }
}
