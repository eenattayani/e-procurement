<?php

namespace App\Domain\Master\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;

/** Master data tidak dihapus, hanya dinonaktifkan. */
class MasterDataPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::MasterView;
    }

    protected function managePermission(): Permission
    {
        return Permission::MasterManage;
    }
}
