<?php

namespace App\Domain\Vendor\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;

/** Usulan blacklist tidak pernah terlihat oleh vendor. */
class VendorBlacklistPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::VendorsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::VendorsManage;
    }
}
