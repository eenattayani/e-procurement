<?php

namespace App\Domain\Evaluation\Enums;

enum AwardMode: string
{
    case Package = 'package';
    case Item = 'item';

    public function label(): string
    {
        return match ($this) {
            self::Package => __('Satu pemenang untuk seluruh paket'),
            self::Item => __('Pemenang per item'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
