<?php

namespace App\Domain\Performance\Enums;

enum PeriodType: string
{
    case Quarter = 'quarter';
    case Semester = 'semester';
    case Year = 'year';

    public function label(): string
    {
        return match ($this) {
            self::Quarter => __('Triwulan'),
            self::Semester => __('Semester'),
            self::Year => __('Tahun'),
        };
    }

    public function months(): int
    {
        return match ($this) {
            self::Quarter => 3,
            self::Semester => 6,
            self::Year => 12,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
