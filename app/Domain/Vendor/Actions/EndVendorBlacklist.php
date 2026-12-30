<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Mengembalikan vendor ke nonaktif, bukan langsung aktif, agar datanya diperiksa lagi (K-27). */
class EndVendorBlacklist extends VendorAction
{
    public function __construct(private readonly VendorNotifier $notifier, private readonly AuditContext $context) {}

    public function execute(VendorBlacklist $blacklist, BlacklistStatus $to, string $event, ?string $note = null): void
    {
        $this->transact($this->context->actor(), function () use ($blacklist, $to, $event, $note): void {
            $vendor = $this->lock($blacklist->vendor);
            $blacklist = VendorBlacklist::query()->lockForUpdate()->findOrFail($blacklist->id);

            if ($blacklist->status !== BlacklistStatus::Active) {
                throw new BusinessRuleException(__('Blacklist ini sudah tidak berlaku.'));
            }

            $blacklist->forceFill(['status' => $to, 'lifted_at' => now()])->save();
            $this->transition($vendor, VendorStatus::Inactive, $event, ['note' => $note]);
            $this->notifier->vendor($vendor, TemplateCode::VendorBlacklistEnded);
        });
    }
}
