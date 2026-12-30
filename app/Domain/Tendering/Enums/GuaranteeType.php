<?php

namespace App\Domain\Tendering\Enums;

enum GuaranteeType: string
{
    case Bid = 'bid';
    case Performance = 'performance';

    public function label(): string
    {
        return match ($this) {
            self::Bid => __('Jaminan penawaran'),
            self::Performance => __('Jaminan pelaksanaan'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
