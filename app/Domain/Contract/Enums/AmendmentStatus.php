<?php

namespace App\Domain\Contract\Enums;

use App\Support\Enums\Badgeable;

enum AmendmentStatus: string implements Badgeable
{
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => __('Menunggu persetujuan'),
            self::Approved => __('Berlaku'),
            self::Rejected => __('Ditolak'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PendingApproval => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
