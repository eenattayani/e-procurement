<?php

namespace App\Domain\Sourcing\Enums;

enum RoundType: string
{
    case Initial = 'initial';
    case Negotiation = 'negotiation';

    public function label(): string
    {
        return match ($this) {
            self::Initial => __('Penawaran awal'),
            self::Negotiation => __('Negosiasi'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
