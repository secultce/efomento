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

    public static function fromSpreadsheet(mixed $value): ?string
    {
        if (is_int($value) || (is_float($value) && floor($value) === $value)) {
            $digits = sprintf('%.0f', $value);
            $value = match (strlen($digits)) {
                9, 10 => str_pad($digits, 11, '0', STR_PAD_LEFT),
                12, 13 => str_pad($digits, 14, '0', STR_PAD_LEFT),
                default => $digits,
            };
        }

        return self::normalize(is_scalar($value) ? (string) $value : null);
    }
}
