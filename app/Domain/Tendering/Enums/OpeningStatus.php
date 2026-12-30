<?php

namespace App\Domain\Tendering\Enums;

use App\Support\Enums\Badgeable;

enum OpeningStatus: string implements Badgeable
{
    case Pending = 'pending';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Menunggu konfirmasi kedua'),
            self::Completed => __('Dibuka'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Completed => 'success',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
