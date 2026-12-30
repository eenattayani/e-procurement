<?php

namespace App\Filament\Admin;

use Filament\Support\Contracts\HasLabel;

enum NavigationGroup implements HasLabel
{
    case Vendors;
    case Master;
    case Organization;
    case Configuration;
    case Supervision;

    public function getLabel(): string
    {
        return match ($this) {
            self::Vendors => __('Vendor'),
            self::Master => __('Master data'),
            self::Organization => __('Organisasi'),
            self::Configuration => __('Konfigurasi'),
            self::Supervision => __('Pengawasan'),
        };
    }
}
