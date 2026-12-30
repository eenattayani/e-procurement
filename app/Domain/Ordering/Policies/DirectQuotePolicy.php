<?php

namespace App\Domain\Ordering\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class DirectQuotePolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::OrdersView;
    }

    protected function managePermission(): Permission
    {
        return Permission::OrdersManage;
    }

    public function delete(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor);
    }
}
