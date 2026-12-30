<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorContact;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Exceptions\BusinessRuleException;

class DeleteVendorContact extends VendorAction
{
    public function execute(User|VendorUser $actor, VendorContact $contact): void
    {
        $this->authorize($actor, 'delete', $contact);

        $this->transact($actor, function () use ($actor, $contact): void {
            $vendor = $this->lock($contact->vendor()->firstOrFail());
            $this->ensureEditable($actor, $vendor);

            if (! $vendor->status->isDraft() && $vendor->contacts()->count() <= 1) {
                throw new BusinessRuleException(__('Vendor harus memiliki minimal satu kontak.'));
            }

            $contact->delete();
        });
    }
}
