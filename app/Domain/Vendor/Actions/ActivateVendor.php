<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorNotifier;
use App\Domain\Vendor\VendorReadiness;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Berlaku untuk pendaftaran baru dan vendor nonaktif. Pemeriksaannya sama (K-27). */
class ActivateVendor extends VendorAction
{
    public function __construct(private readonly VendorReadiness $readiness, private readonly VendorNotifier $notifier) {}

    public function execute(User $actor, Vendor $vendor): Vendor
    {
        $this->authorize($actor, 'verify', $vendor);

        return $this->transact($actor, function () use ($actor, $vendor): Vendor {
            $vendor = $this->lock($vendor);

            if ($this->isSubmitter($actor, $vendor->submitted_by_type, $vendor->submitted_by_id)) {
                throw new BusinessRuleException(__('Anda mengajukan vendor ini, sehingga pengaktifannya harus dilakukan petugas lain.'));
            }

            $this->transition($vendor, VendorStatus::Active, 'vendor.activated');

            $missing = $this->readiness->missingForActivation($vendor);

            if ($missing !== []) {
                throw new BusinessRuleException(implode(' ', $missing));
            }

            $vendor->forceFill(['activated_at' => now()])->save();
            $this->notifier->vendor($vendor, TemplateCode::VendorActivated);

            return $vendor;
        });
    }
}
