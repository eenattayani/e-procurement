<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

class RequestVendorRevision extends VendorAction
{
    public function __construct(private readonly VendorNotifier $notifier) {}

    public function execute(User $actor, Vendor $vendor, ?string $note): Vendor
    {
        $this->authorize($actor, 'verify', $vendor);

        Validator::make(['note' => $note], ['note' => ['required', 'string', 'max:1000']], attributes: ['note' => __('Catatan')])->validate();

        return $this->transact($actor, function () use ($vendor, $note): Vendor {
            $vendor = $this->lock($vendor);
            $this->transition($vendor, VendorStatus::Revision, 'vendor.revision_requested', ['note' => $note]);
            $vendor->forceFill(['revision_note' => $note])->save();

            $this->notifier->vendor($vendor, TemplateCode::VendorRevisionRequested, ['catatan' => (string) $note]);

            return $vendor;
        });
    }
}
