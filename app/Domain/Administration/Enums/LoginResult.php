<?php

namespace App\Domain\Administration\Enums;

enum LoginResult: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Locked = 'locked';
    case Logout = 'logout';

    public function label(): string
    {
        return match ($this) {
            self::Success => __('Berhasil'),
            self::Failed => __('Gagal'),
            self::Locked => __('Terkunci'),
            self::Logout => __('Keluar'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Success => 'success',
            self::Failed => 'danger',
            self::Locked => 'warning',
            self::Logout => 'gray',
        };
    }
}
