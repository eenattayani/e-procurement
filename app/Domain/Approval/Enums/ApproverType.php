<?php

namespace App\Domain\Approval\Enums;

enum ApproverType: string
{
    case DivisionHead = 'division_head';
    case Role = 'role';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::DivisionHead => __('Kepala divisi pemohon'),
            self::Role => __('Peran'),
            self::User => __('Pengguna tertentu'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
