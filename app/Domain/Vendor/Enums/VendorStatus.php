<?php

namespace App\Domain\Vendor\Enums;

enum VendorStatus: string
{
    case Registered = 'registered';
    case Verification = 'verification';
    case Revision = 'revision';
    case Active = 'active';
    case Inactive = 'inactive';
    case Blacklisted = 'blacklisted';

    public function label(): string
    {
        return match ($this) {
            self::Registered => __('Terdaftar'),
            self::Verification => __('Verifikasi'),
            self::Revision => __('Revisi'),
            self::Active => __('Aktif'),
            self::Inactive => __('Nonaktif'),
            self::Blacklisted => __('Blacklist'),
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Registered, self::Revision => [self::Verification],
            self::Verification => [self::Revision, self::Active],
            self::Active => [self::Inactive, self::Blacklisted],
            self::Inactive => [self::Active, self::Blacklisted],
            self::Blacklisted => [self::Inactive],
        };
    }
}
