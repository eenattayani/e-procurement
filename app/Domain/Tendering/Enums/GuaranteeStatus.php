<?php

namespace App\Domain\Tendering\Enums;

use App\Support\Enums\Badgeable;

enum GuaranteeStatus: string implements Badgeable
{
    case Active = 'active';
    case Returned = 'returned';
    case Claimed = 'claimed';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Disimpan'),
            self::Returned => __('Dikembalikan'),
            self::Claimed => __('Dicairkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'info',
            self::Returned => 'success',
            self::Claimed => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
