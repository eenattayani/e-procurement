<?php

namespace App\Domain\Tendering\Enums;

enum EnvelopeMode: string
{
    case Single = 'single';
    case Two = 'two';

    public function label(): string
    {
        return match ($this) {
            self::Single => __('Satu sampul'),
            self::Two => __('Dua sampul (teknis dan harga)'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
