<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Domain\Vendor\Models\VendorDocument;

/** Dijalankan harian: memulai blacklist yang tanggalnya tiba dan mengakhiri yang masanya habis. */
class UpdateVendorBlacklists extends VendorAction
{
    public function __construct(private readonly EnforceVendorBlacklist $enforce, private readonly EndVendorBlacklist $end) {}

    /** @return array{started: int, ended: int} */
    public function execute(): array
    {
        $today = VendorDocument::today();
        // Yang berakhir diproses lebih dulu. Tanggal akhir masih termasuk masa berlaku.
        $ended = VendorBlacklist::query()->where('status', BlacklistStatus::Active)->where('ends_at', '<', $today)->get();
        $ended->each(fn (VendorBlacklist $blacklist) => $this->end->execute($blacklist, BlacklistStatus::Ended, 'vendor.blacklist_ended'));

        $started = VendorBlacklist::query()->where('status', BlacklistStatus::Scheduled)->where('starts_at', '<=', $today)->get();
        $started->each(fn (VendorBlacklist $blacklist) => $this->enforce->execute($blacklist));

        return ['started' => $started->count(), 'ended' => $ended->count()];
    }
}
