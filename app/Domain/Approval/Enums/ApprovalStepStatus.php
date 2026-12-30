<?php

namespace App\Domain\Approval\Enums;

use App\Support\Enums\Badgeable;

enum ApprovalStepStatus: string implements Badgeable
{
    case Waiting = 'waiting';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revision = 'revision';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => __('Belum giliran'),
            self::Pending => __('Menunggu keputusan'),
            self::Approved => __('Disetujui'),
            self::Rejected => __('Ditolak'),
            self::Revision => __('Minta revisi'),
            self::Skipped => __('Tidak dilanjutkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Waiting, self::Skipped => 'gray',
            self::Pending => 'info',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Revision => 'warning',
        };
    }
}
