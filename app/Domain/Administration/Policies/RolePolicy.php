<?php

namespace App\Domain\Administration\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Role;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class RolePolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::RolesView;
    }

    protected function managePermission(): Permission
    {
        return Permission::RolesManage;
    }

    public function delete(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record instanceof Role && ! $record->is_system;
    }
}
