<?php

namespace App\Domain\Master\Enums;

enum TaxKind: string
{
    case Addition = 'addition';
    case Withholding = 'withholding';

    public function label(): string
    {
        return match ($this) {
            self::Addition => __('Penambah'),
            self::Withholding => __('Pemotong'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
