<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;

/** Mencabut blacklist sebelum masanya habis. Vendor menjadi nonaktif dan perlu diaktifkan kembali (K-27). */
class LiftVendorBlacklist extends VendorAction
{
    public function __construct(private readonly EndVendorBlacklist $end) {}

    public function execute(User $actor, VendorBlacklist $blacklist, ?string $reason): VendorBlacklist
    {
        $this->authorize($actor, 'lift', $blacklist);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($blacklist, $reason): VendorBlacklist {
            $vendor = $this->lock($blacklist->vendor);
            $blacklist = VendorBlacklist::query()->lockForUpdate()->findOrFail($blacklist->id);

            if ($blacklist->status === BlacklistStatus::Active) {
                $this->end->execute($blacklist, BlacklistStatus::Lifted, 'vendor.blacklist_lifted', (string) $reason);

                return $blacklist->refresh();
            }

            if ($blacklist->status !== BlacklistStatus::Scheduled) {
                throw new BusinessRuleException(__('Blacklist ini sudah tidak berlaku.'));
            }

            $blacklist->forceFill(['status' => BlacklistStatus::Lifted, 'lifted_at' => now()])->save();
            Audit::record('vendor.blacklist_lifted', $vendor, properties: ['note' => $reason]);

            return $blacklist;
        });
    }
}
