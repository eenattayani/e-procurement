<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Domain\Vendor\VendorNotifier;
use App\Domain\Vendor\VendorReadiness;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

class SubmitVendorForVerification extends VendorAction
{
    public function __construct(private readonly VendorReadiness $readiness, private readonly VendorNotifier $notifier) {}

    public function execute(User|VendorUser $actor, Vendor $vendor): Vendor
    {
        $this->authorize($actor, 'update', $vendor);

        return $this->transact($actor, function () use ($actor, $vendor): Vendor {
            $vendor = $this->lock($vendor);
            $this->transition($vendor, VendorStatus::Verification, 'vendor.submitted');

            $missing = $this->readiness->missingForSubmission($vendor);

            if ($missing !== []) {
                throw new BusinessRuleException(__('Lengkapi dulu: :items.', ['items' => implode(', ', $missing)]));
            }

            $vendor->submittedBy()->associate($actor);
            $vendor->forceFill(['submitted_at' => now(), 'revision_note' => null])->save();

            $this->notifier->staff(Permission::VendorsVerify, $vendor, TemplateCode::VendorSubmitted);
            $this->notifier->staff(Permission::VendorsVerifyBank, $vendor, TemplateCode::VendorBankSubmitted);

            return $vendor;
        });
    }
}
