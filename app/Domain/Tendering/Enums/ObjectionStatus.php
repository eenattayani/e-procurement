<?php

namespace App\Domain\Tendering\Enums;

use App\Support\Enums\Badgeable;

enum ObjectionStatus: string implements Badgeable
{
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => __('Menunggu jawaban'),
            self::Accepted => __('Diterima'),
            self::Rejected => __('Ditolak'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'warning',
            self::Accepted => 'success',
            self::Rejected => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
