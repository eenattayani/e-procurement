<?php

namespace App\Domain\Requisition\Enums;

use App\Support\Enums\Badgeable;

enum MethodChangeStatus: string implements Badgeable
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => __('Menunggu persetujuan'),
            self::Approved => __('Disetujui'),
            self::Rejected => __('Ditolak'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Proposed => 'info',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
