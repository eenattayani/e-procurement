<?php

namespace App\Domain\Contract\Enums;

use App\Support\Enums\Badgeable;

enum TermStatus: string implements Badgeable
{
    case Pending = 'pending';
    case Received = 'received';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Belum selesai'),
            self::Received => __('Selesai'),
        };
    }

    public function color(): string
    {
        return $this === self::Received ? 'success' : 'gray';
    }
}
