<?php

namespace App\Domain\Sourcing\Enums;

use App\Support\Enums\Badgeable;

enum BidStatus: string implements Badgeable
{
    case Submitted = 'submitted';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => __('Berlaku'),
            self::Superseded => __('Digantikan'),
            self::Withdrawn => __('Ditarik'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'success',
            self::Superseded => 'gray',
            self::Withdrawn => 'warning',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
