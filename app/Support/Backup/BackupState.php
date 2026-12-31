<?php

namespace App\Support\Backup;

use App\Support\Enums\Badgeable;

enum BackupState: string implements Badgeable
{
    case Success = 'success';
    case LocalOnly = 'local_only';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Success => __('Berhasil'),
            self::LocalOnly => __('Hanya di server ini'),
            self::Failed => __('Gagal'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Success => 'success',
            self::LocalOnly => 'warning',
            self::Failed => 'danger',
        };
    }
}
