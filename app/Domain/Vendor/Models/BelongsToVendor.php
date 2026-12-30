<?php

namespace App\Domain\Vendor\Models;

/** Data milik satu vendor. Dipakai Policy untuk memisahkan data antar vendor. */
interface BelongsToVendor
{
    public function ownerVendorId(): int;
}
