<?php

namespace App\Domain\Evaluation\Enums;

use App\Support\Enums\Badgeable;

enum AwardStatus: string implements Badgeable
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => __('Diusulkan'),
            self::Approved => __('Disetujui'),
            self::Rejected => __('Tidak disetujui'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Proposed => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
