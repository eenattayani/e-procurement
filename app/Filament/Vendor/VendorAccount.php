<?php

namespace App\Filament\Vendor;

use App\Domain\Vendor\Models\VendorUser;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;

/** Akun vendor yang sedang login. Akun nonaktif diperlakukan seperti belum login. */
final class VendorAccount
{
    public static function find(): ?VendorUser
    {
        $user = Filament::auth()->user();

        return $user instanceof VendorUser && $user->is_active ? $user : null;
    }

    public static function current(): VendorUser
    {
        return self::find() ?? throw new AuthorizationException;
    }
}
