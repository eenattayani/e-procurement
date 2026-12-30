<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Domain\Vendor\Models\VendorDocument;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval. Blacklist yang belum mulai menunggu jadwal harian. */
class ResolveVendorBlacklist extends VendorAction
{
    public function __construct(private readonly EnforceVendorBlacklist $enforce, private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, VendorBlacklist $blacklist): void
    {
        if (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true) || ! $request->approvable()->is($blacklist)) {
            throw new BusinessRuleException(__('Usulan blacklist belum diputuskan.'));
        }

        $actor = $this->context->actor();

        $this->transact($actor, function () use ($request, $blacklist, $actor): void {
            $vendor = $this->lock($blacklist->vendor);

            if ($request->status === ApprovalStatus::Rejected) {
                $blacklist->forceFill(['status' => BlacklistStatus::Rejected])->save();
                Audit::record('vendor.blacklist_rejected', $vendor);

                return;
            }

            $today = VendorDocument::today();

            if ($blacklist->ends_at !== null && $blacklist->ends_at->toDateString() < $today) {
                throw new BusinessRuleException(__('Masa berlaku usulan ini sudah lewat. Tolak, lalu buat usulan baru.'));
            }

            $blacklist->forceFill(['status' => BlacklistStatus::Scheduled, 'approved_by' => $actor?->getKey(), 'approved_at' => now()])->save();

            if ($blacklist->starts_at->toDateString() > $today) {
                Audit::record('vendor.blacklist_scheduled', $vendor);
            } else {
                $this->enforce->execute($blacklist);
            }
        });
    }
}
