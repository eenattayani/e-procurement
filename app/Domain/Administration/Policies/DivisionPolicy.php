<?php

namespace App\Domain\Administration\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;

class DivisionPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::DivisionsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::DivisionsManage;
    }
}
