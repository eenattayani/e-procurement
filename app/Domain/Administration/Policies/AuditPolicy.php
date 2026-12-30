<?php

namespace App\Domain\Administration\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;

class AuditPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::AuditView;
    }
}
