<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Domain\Vendor\Models\VendorDocument;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;

/** Usulan tidak mengubah status vendor. Pemberlakuannya menunggu persetujuan di Fase 2 (K-16). */
class ProposeVendorBlacklist extends VendorAction
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, Vendor $vendor, array $data): VendorBlacklist
    {
        $this->authorize($actor, 'restrict', $vendor);

        $today = VendorDocument::today();
        $validated = Validator::make($data, [
            'reason' => ['required', 'string', 'max:2000'],
            'starts_at' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"],
            'ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
        ], attributes: ['reason' => __('Alasan'), 'starts_at' => __('Mulai berlaku'), 'ends_at' => __('Berlaku sampai')])->validate();

        return $this->transact($actor, function () use ($actor, $vendor, $validated): VendorBlacklist {
            $vendor = $this->lock($vendor);

            if (! in_array(VendorStatus::Blacklisted, $vendor->status->allowedTransitions(), true)) {
                throw new BusinessRuleException(__('Hanya vendor aktif atau nonaktif yang dapat diusulkan masuk blacklist.'));
            }

            if ($vendor->blacklists()->where('status', BlacklistStatus::Proposed)->exists()) {
                throw new BusinessRuleException(__('Vendor ini sudah memiliki usulan blacklist yang belum diputuskan.'));
            }

            $blacklist = $vendor->blacklists()->make($validated);
            $blacklist->forceFill(['status' => BlacklistStatus::Proposed, 'proposed_by' => $actor->id])->save();

            Audit::record('vendor.blacklist_proposed', $vendor, properties: ['note' => $validated['reason']]);

            return $blacklist;
        });
    }
}
