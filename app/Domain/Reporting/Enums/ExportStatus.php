<?php

namespace App\Domain\Reporting\Enums;

use App\Support\Enums\Badgeable;

enum ExportStatus: string implements Badgeable
{
    case Queued = 'queued';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => __('Sedang disiapkan'),
            self::Completed => __('Siap diunduh'),
            self::Failed => __('Gagal'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued => 'info',
            self::Completed => 'success',
            self::Failed => 'danger',
        };
    }
}
