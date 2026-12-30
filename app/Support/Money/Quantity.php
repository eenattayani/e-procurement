<?php

namespace App\Support\Money;

/** Penulisan kuantitas DECIMAL(15,4) tanpa nol di belakang koma. */
final class Quantity
{
    public static function format(string $quantity): string
    {
        return str_replace('.', ',', self::trim($quantity));
    }

    public static function trim(string $quantity): string
    {
        return str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;
    }
}
