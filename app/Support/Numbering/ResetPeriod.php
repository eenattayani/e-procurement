<?php

namespace App\Support\Numbering;

use Carbon\CarbonInterface;

enum ResetPeriod: string
{
    case Yearly = 'yearly';
    case Monthly = 'monthly';
    case Never = 'never';

    public function label(): string
    {
        return match ($this) {
            self::Yearly => __('Tahunan'),
            self::Monthly => __('Bulanan'),
            self::Never => __('Tidak pernah'),
        };
    }

    public function key(CarbonInterface $date): string
    {
        return match ($this) {
            self::Yearly => $date->format('Y'),
            self::Monthly => $date->format('Y-m'),
            self::Never => 'all',
        };
    }
}
