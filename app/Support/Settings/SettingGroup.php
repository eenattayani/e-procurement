<?php

namespace App\Support\Settings;

enum SettingGroup: string
{
    case Identity = 'identity';
    case Security = 'security';
    case Vendor = 'vendor';
    case Files = 'files';
    case Mail = 'mail';

    public function label(): string
    {
        return match ($this) {
            self::Identity => __('Identitas'),
            self::Security => __('Keamanan'),
            self::Vendor => __('Vendor'),
            self::Files => __('Berkas'),
            self::Mail => __('Email'),
        };
    }
}
