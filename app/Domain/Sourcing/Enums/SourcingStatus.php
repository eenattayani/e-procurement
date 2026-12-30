<?php

namespace App\Domain\Sourcing\Enums;

use App\Support\Enums\Badgeable;

enum SourcingStatus: string implements Badgeable
{
    case Draft = 'draft';
    case Published = 'published';
    case Closed = 'closed';
    case Evaluation = 'evaluation';
    case AwardApproval = 'award_approval';
    case Awarded = 'awarded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Published => __('Menerima penawaran'),
            self::Closed => __('Ditutup, belum dibuka'),
            self::Evaluation => __('Evaluasi'),
            self::AwardApproval => __('Persetujuan pemenang'),
            self::Awarded => __('Pemenang ditetapkan'),
            self::Failed => __('Gagal'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Published => 'info',
            self::Closed, self::AwardApproval => 'warning',
            self::Evaluation => 'primary',
            self::Awarded => 'success',
            self::Failed => 'danger',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Published, self::Cancelled],
            self::Published => [self::Closed, self::Cancelled],
            self::Closed => [self::Evaluation, self::Failed, self::Cancelled],
            self::Evaluation => [self::AwardApproval, self::Failed, self::Cancelled],
            self::AwardApproval => [self::Evaluation, self::Awarded],
            self::Awarded, self::Failed, self::Cancelled => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
