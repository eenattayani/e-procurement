<?php

namespace App\Domain\Approval\Enums;

use App\Support\Enums\Badgeable;

enum ApprovalStatus: string implements Badgeable
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revision = 'revision';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Menunggu persetujuan'),
            self::Approved => __('Disetujui'),
            self::Rejected => __('Ditolak'),
            self::Revision => __('Diminta revisi'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Revision => 'warning',
            self::Cancelled => 'gray',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
