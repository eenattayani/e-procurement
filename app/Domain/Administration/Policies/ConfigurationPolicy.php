<?php

namespace App\Domain\Administration\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;

class ConfigurationPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ConfigurationView;
    }

    protected function managePermission(): Permission
    {
        return Permission::ConfigurationManage;
    }
}
