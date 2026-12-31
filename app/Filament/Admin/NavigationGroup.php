<?php

namespace App\Filament\Admin;

use Filament\Support\Contracts\HasLabel;

enum NavigationGroup implements HasLabel
{
    case Procurement;
    case Budgeting;
    case Vendors;
    case Reports;
    case Master;
    case Organization;
    case Configuration;
    case Supervision;

    public function getLabel(): string
    {
        return match ($this) {
            self::Procurement => __('Pengadaan'),
            self::Budgeting => __('Rencana dan anggaran'),
            self::Vendors => __('Vendor'),
            self::Reports => __('Laporan'),
            self::Master => __('Master data'),
            self::Organization => __('Organisasi'),
            self::Configuration => __('Konfigurasi'),
            self::Supervision => __('Pengawasan'),
        };
    }
}
