<?php

namespace App\Domain\Administration\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;

class UserPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::UsersView;
    }

    protected function managePermission(): Permission
    {
        return Permission::UsersManage;
    }
}
