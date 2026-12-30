<?php

namespace App\Domain\Sourcing\Enums;

/** Satu sampul memuat semuanya. Pada dua sampul, sampul teknis tidak memuat harga. */
enum EnvelopeKind: string
{
    case Single = 'single';
    case Technical = 'technical';
    case Price = 'price';

    public function label(): string
    {
        return match ($this) {
            self::Single => __('Satu sampul'),
            self::Technical => __('Sampul teknis'),
            self::Price => __('Sampul harga'),
        };
    }

    public function hasPrices(): bool
    {
        return $this !== self::Technical;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
