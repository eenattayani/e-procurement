<?php

namespace App\Domain\Receiving\Enums;

use App\Support\Enums\Badgeable;

enum ReceiptStatus: string implements Badgeable
{
    case Draft = 'draft';
    case Inspected = 'inspected';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Inspected => __('Sudah diperiksa'),
            self::Posted => __('Diterima'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Inspected => 'info',
            self::Posted => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Inspected, self::Cancelled],
            self::Inspected => [self::Draft, self::Posted, self::Cancelled],
            self::Posted => [self::Cancelled],
            self::Cancelled => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
