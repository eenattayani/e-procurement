<?php

namespace App\Domain\Vendor\Enums;

use App\Support\Enums\Badgeable;

enum BlacklistStatus: string implements Badgeable
{
    case Proposed = 'proposed';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';
    /** Disetujui, tetapi tanggal mulainya belum tiba. */
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Ended = 'ended';
    case Lifted = 'lifted';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => __('Diusulkan'),
            self::Cancelled => __('Dibatalkan'),
            self::Rejected => __('Ditolak'),
            self::Scheduled => __('Disetujui, belum mulai'),
            self::Active => __('Berlaku'),
            self::Ended => __('Selesai'),
            self::Lifted => __('Dicabut'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Proposed => 'warning',
            self::Active => 'danger',
            self::Scheduled => 'info',
            self::Cancelled, self::Rejected, self::Ended, self::Lifted => 'gray',
        };
    }

    /** @return list<self> Hanya boleh ada satu yang masih berjalan per vendor. */
    public static function open(): array
    {
        return [self::Proposed, self::Scheduled, self::Active];
    }
}
