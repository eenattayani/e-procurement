<?php

namespace App\Domain\Vendor\Enums;

/** Persetujuan dan pemberlakuan disambungkan ke mesin approval di Fase 2 (K-16). */
enum BlacklistStatus: string
{
    case Proposed = 'proposed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => __('Diusulkan'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Proposed => 'warning',
            self::Cancelled => 'gray',
        };
    }
}
