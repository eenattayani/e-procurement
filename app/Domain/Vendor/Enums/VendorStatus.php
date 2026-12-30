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

    public function color(): string
    {
        return match ($this) {
            self::Registered => 'gray',
            self::Verification => 'info',
            self::Revision => 'warning',
            self::Active => 'success',
            self::Inactive => 'gray',
            self::Blacklisted => 'danger',
        };
    }

    /** Vendor masih melengkapi data dan belum pernah disetujui. */
    public function isDraft(): bool
    {
        return in_array($this, [self::Registered, self::Revision], true);
    }

    /** Data vendor terkunci selama diperiksa atau saat diblacklist. */
    public function acceptsVendorChanges(): bool
    {
        return ! in_array($this, [self::Verification, self::Blacklisted], true);
    }

    /** Dokumen dan rekening dapat diputuskan. Berkas vendor yang belum mengajukan belum diperiksa. */
    public function acceptsReview(): bool
    {
        return in_array($this, [self::Verification, self::Active, self::Inactive], true);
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
