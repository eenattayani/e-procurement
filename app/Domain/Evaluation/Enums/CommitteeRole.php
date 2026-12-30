<?php

namespace App\Domain\Evaluation\Enums;

enum CommitteeRole: string
{
    case Chair = 'chair';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Chair => __('Ketua'),
            self::Member => __('Anggota'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
