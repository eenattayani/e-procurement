<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Memberlakukan blacklist yang sudah disetujui. Alasannya tidak dikirim ke vendor. */
class EnforceVendorBlacklist extends VendorAction
{
    public function __construct(private readonly VendorNotifier $notifier, private readonly AuditContext $context) {}

    public function execute(VendorBlacklist $blacklist): void
    {
        $this->transact($this->context->actor(), function () use ($blacklist): void {
            $vendor = $this->lock($blacklist->vendor);
            $blacklist = VendorBlacklist::query()->lockForUpdate()->findOrFail($blacklist->id);

            if ($blacklist->status !== BlacklistStatus::Scheduled || $blacklist->approved_at === null) {
                throw new BusinessRuleException(__('Blacklist ini belum disetujui atau sudah diberlakukan.'));
            }

            $blacklist->forceFill(['status' => BlacklistStatus::Active])->save();
            $vendor->forceFill(['is_avl' => false, 'avl_since' => null]);
            $this->transition($vendor, VendorStatus::Blacklisted, 'vendor.blacklisted', ['note' => $blacklist->reason]);
            $this->notifier->vendor($vendor, TemplateCode::VendorBlacklisted);
        });
    }
}
