<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Audit\Audit;

/** AVL (Approved Vendor List) menandai vendor pilihan di antara vendor aktif. */
class SetVendorAvl extends VendorAction
{
    public function __construct(private readonly VendorEligibility $eligibility) {}

    public function execute(User $actor, Vendor $vendor, bool $listed): Vendor
    {
        $this->authorize($actor, 'verify', $vendor);

        return $this->transact($actor, function () use ($vendor, $listed): Vendor {
            $vendor = $this->lock($vendor);

            if ($vendor->is_avl === $listed) {
                return $vendor;
            }

            if ($listed) {
                $this->eligibility->ensureEligible($vendor);
            }

            $vendor->forceFill(['is_avl' => $listed, 'avl_since' => $listed ? now() : null])->save();
            Audit::record($listed ? 'vendor.avl_added' : 'vendor.avl_removed', $vendor);

            return $vendor;
        });
    }
}
