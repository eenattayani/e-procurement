<?php

namespace App\Domain\Vendor\Enums;

/** Status pemeriksaan dokumen dan rekening vendor. */
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Replaced = 'replaced';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Menunggu pemeriksaan'),
            self::Verified => __('Terverifikasi'),
            self::Rejected => __('Ditolak'),
            self::Replaced => __('Diganti'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Verified => 'success',
            self::Rejected => 'danger',
            self::Replaced => 'gray',
        };
    }
}
