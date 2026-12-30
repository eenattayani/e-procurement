<?php

namespace App\Domain\Sourcing\Enums;

/** Tender memakai tabel yang sama dan ditambahkan bersama modul E-Tendering (K-07). */
enum SourcingType: string
{
    case Rfq = 'rfq';

    public function label(): string
    {
        return match ($this) {
            self::Rfq => __('RFQ'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
