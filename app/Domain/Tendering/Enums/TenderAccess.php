<?php

namespace App\Domain\Tendering\Enums;

/** Siapa yang boleh mendaftar. RFQ selalu terbatas. */
enum TenderAccess: string
{
    case Open = 'open';
    case Limited = 'limited';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Terbuka'),
            self::Limited => __('Terbatas'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
