<?php

namespace App\Domain\Planning\Enums;

use App\Support\Enums\Badgeable;

enum PlanStatus: string implements Badgeable
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Active = 'active';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Submitted => __('Menunggu persetujuan'),
            self::Active => __('Berlaku'),
            self::Superseded => __('Digantikan revisi'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Superseded => 'gray',
            self::Submitted => 'info',
            self::Active => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** @return list<self> Tolak dan minta revisi sama-sama kembali ke draft (K-08). */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::Draft, self::Active],
            self::Active => [self::Superseded],
            self::Superseded, self::Cancelled => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
