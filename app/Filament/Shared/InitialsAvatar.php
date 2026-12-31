<?php

namespace App\Filament\Shared;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Gambar inisial dibuat di server sendiri, sehingga nama pengguna tidak dikirim ke layanan luar. */
class InitialsAvatar implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $words = preg_split('/[^\pL\pN]+/u', Filament::getNameForDefaultAvatar($record), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = Str::upper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2))));

        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#1f2937"/>'
            .'<text x="32" y="33" fill="#fff" font-family="sans-serif" font-size="26" text-anchor="middle" dominant-baseline="central">'.e($initials).'</text></svg>',
        );
    }
}
