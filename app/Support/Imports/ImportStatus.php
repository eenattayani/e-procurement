<?php

namespace App\Support\Imports;

use App\Support\Enums\Badgeable;

enum ImportStatus: string implements Badgeable
{
    case Preview = 'preview';
    case Queued = 'queued';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Preview => __('Menunggu konfirmasi'),
            self::Queued => __('Sedang diimpor'),
            self::Completed => __('Selesai'),
            self::Failed => __('Terhenti'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Preview => 'warning',
            self::Queued => 'info',
            self::Completed => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Preview => [self::Queued, self::Cancelled],
            self::Queued => [self::Completed, self::Failed],
            self::Failed => [self::Queued],
            self::Completed, self::Cancelled => [],
        };
    }
}
