<?php

namespace App\Domain\Vendor\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Vendor\Models\VendorDocument;
use Illuminate\Foundation\Auth\User as Authenticatable;

class VendorDocumentPolicy extends VendorOwnedPolicy
{
    /** Pengunggah tidak boleh memeriksa dokumennya sendiri. */
    public function review(Authenticatable $actor, VendorDocument $document): bool
    {
        return $this->allows($actor, Permission::VendorsVerify)
            && ! ($document->submitted_by_type === $actor->getMorphClass() && $document->submitted_by_id === $actor->getKey());
    }
}
