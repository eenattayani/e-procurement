<?php

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;

return [

    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    // Akun internal dan akun vendor memakai guard serta tabel terpisah.
    'guards' => [
        'web' => ['driver' => 'session', 'provider' => 'users'],
        'vendor' => ['driver' => 'session', 'provider' => 'vendor_users'],
    ],

    'providers' => [
        'users' => ['driver' => 'eloquent', 'model' => User::class],
        'vendor_users' => ['driver' => 'eloquent', 'model' => VendorUser::class],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
        'vendor_users' => [
            'provider' => 'vendor_users',
            'table' => 'vendor_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
