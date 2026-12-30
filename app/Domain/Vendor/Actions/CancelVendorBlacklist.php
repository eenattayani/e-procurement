<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CancelApproval;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

class CancelVendorBlacklist extends VendorAction
{
    public function __construct(private readonly CancelApproval $cancelApproval) {}

    public function execute(User $actor, VendorBlacklist $blacklist): VendorBlacklist
    {
        $this->authorize($actor, 'update', $blacklist);

        return $this->transact($actor, function () use ($actor, $blacklist): VendorBlacklist {
            $vendor = $this->lock(Vendor::query()->findOrFail($blacklist->vendor_id));
            $blacklist = VendorBlacklist::query()->lockForUpdate()->findOrFail($blacklist->id);

            if ($blacklist->status !== BlacklistStatus::Proposed) {
                throw new BusinessRuleException(__('Usulan ini sudah diputuskan atau dibatalkan.'));
            }

            $this->cancelApproval->execute($actor, $blacklist);
            $blacklist->forceFill(['status' => BlacklistStatus::Cancelled])->save();
            Audit::record('vendor.blacklist_cancelled', $vendor);

            return $blacklist;
        });
    }
}
