<?php

namespace App\Support\Settings;

enum SettingGroup: string
{
    case Identity = 'identity';
    case Security = 'security';
    case Approval = 'approval';
    case Procurement = 'procurement';
    case Vendor = 'vendor';
    case Files = 'files';
    case Reports = 'reports';
    case Mail = 'mail';
    case Api = 'api';
    /** Pengaturan milik kode khusus klien. */
    case Extension = 'extension';

    public function label(): string
    {
        return match ($this) {
            self::Identity => __('Identitas'),
            self::Security => __('Keamanan'),
            self::Approval => __('Persetujuan'),
            self::Procurement => __('Pengadaan dan anggaran'),
            self::Vendor => __('Vendor'),
            self::Files => __('Berkas'),
            self::Reports => __('Laporan'),
            self::Mail => __('Email'),
            self::Api => __('REST API'),
            self::Extension => __('Penyesuaian'),
        };
    }
}
