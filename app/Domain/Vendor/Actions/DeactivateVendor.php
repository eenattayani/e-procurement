<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

class DeactivateVendor extends VendorAction
{
    public function __construct(private readonly VendorNotifier $notifier) {}

    public function execute(User $actor, Vendor $vendor, ?string $reason): Vendor
    {
        $this->authorize($actor, 'restrict', $vendor);

        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($vendor, $reason): Vendor {
            $vendor = $this->lock($vendor);

            // Blacklist yang berakhir memakai alur tersendiri, bukan penonaktifan biasa.
            if ($vendor->status !== VendorStatus::Active) {
                throw new BusinessRuleException(__('Hanya vendor aktif yang dapat dinonaktifkan.'));
            }

            $vendor->forceFill(['is_avl' => false, 'avl_since' => null]);
            $this->transition($vendor, VendorStatus::Inactive, 'vendor.deactivated', ['note' => $reason]);
            $this->notifier->vendor($vendor, TemplateCode::VendorDeactivated, ['alasan' => (string) $reason]);

            return $vendor;
        });
    }
}
