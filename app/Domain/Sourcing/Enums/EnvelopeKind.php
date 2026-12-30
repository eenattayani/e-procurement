<?php

namespace App\Domain\Sourcing\Enums;

/** RFQ memakai satu sampul. Dua sampul ditambahkan bersama modul E-Tendering. */
enum EnvelopeKind: string
{
    case Single = 'single';

    public function label(): string
    {
        return match ($this) {
            self::Single => __('Satu sampul'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
