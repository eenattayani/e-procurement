<?php

namespace App\Domain\Requisition\Enums;

use App\Support\Enums\Badgeable;

enum RequisitionPriority: string implements Badgeable
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Rendah'),
            self::Normal => __('Normal'),
            self::High => __('Tinggi'),
            self::Urgent => __('Mendesak'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Low, self::Normal => 'gray',
            self::High => 'warning',
            self::Urgent => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
