<?php

namespace App\Domain\Budget\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\DivisionScopedPolicy;

class BudgetPolicy extends DivisionScopedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::BudgetsView;
    }

    protected function viewAllPermission(): Permission
    {
        return Permission::BudgetsViewAll;
    }

    protected function managePermission(): Permission
    {
        return Permission::BudgetsManage;
    }
}
