<?php

namespace App\Domain\Ordering\Enums;

enum OrderSource: string
{
    case Award = 'award';
    case Direct = 'direct';

    public function label(): string
    {
        return match ($this) {
            self::Award => __('Hasil pemenang'),
            self::Direct => __('Pembelian langsung'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
