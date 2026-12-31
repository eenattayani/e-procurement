<?php

namespace App\Domain\Performance\Enums;

use App\Support\Enums\Badgeable;

enum EvaluationStatus: string implements Badgeable
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Final = 'final';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Submitted => __('Menunggu persetujuan'),
            self::Final => __('Final'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted => 'info',
            self::Final => 'success',
        };
    }

    /** @return list<self> Tolak dan minta revisi sama-sama kembali ke draft (K-08). */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted],
            self::Submitted => [self::Draft, self::Final],
            self::Final => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
