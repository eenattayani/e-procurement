<?php

namespace App\Support\Money;

use InvalidArgumentException;
use RoundingMode;

/** Penulisan kuantitas DECIMAL(15,4) tanpa nol di belakang koma. */
final class Quantity
{
    public static function format(string $quantity): string
    {
        return str_replace('.', ',', self::trim($quantity));
    }

    /** Nilai evaluasi tersimpan 4 desimal dan ditampilkan 2 desimal. */
    public static function score(string $score): string
    {
        return str_replace('.', ',', Money::of($score)->amount);
    }

    public static function add(string $a, string $b): string
    {
        return bcadd(self::numeric($a), self::numeric($b), 4);
    }

    public static function subtract(string $a, string $b): string
    {
        return bcsub(self::numeric($a), self::numeric($b), 4);
    }

    /** Dibulatkan ke empat desimal. */
    public static function percentage(string $quantity, string $percent): string
    {
        return bcround(bcdiv(bcmul(self::numeric($quantity), self::numeric($percent), 12), '100', 12), 4, RoundingMode::HalfAwayFromZero);
    }

    public static function compare(string $a, string $b): int
    {
        return bccomp(self::numeric($a), self::numeric($b), 4);
    }

    public static function min(string $a, string $b): string
    {
        return self::compare($a, $b) <= 0 ? $a : $b;
    }

    /** @return numeric-string */
    private static function numeric(string $quantity): string
    {
        return is_numeric($quantity) ? $quantity : throw new InvalidArgumentException("Kuantitas tidak valid: {$quantity}");
    }

    public static function trim(string $quantity): string
    {
        return str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;
    }
}
