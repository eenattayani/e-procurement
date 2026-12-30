<?php

namespace App\Support\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Default menolak. Turunan menyatakan izin lihat dan kelola, lalu mempersempit bila perlu. */
abstract class InternalPolicy
{
    abstract protected function viewPermission(): Permission;

    protected function managePermission(): ?Permission
    {
        return null;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, $this->viewPermission());
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->allows($actor, $this->viewPermission());
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->canManage($actor);
    }

    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor);
    }

    public function delete(Authenticatable $actor, ?Model $record = null): bool
    {
        return false;
    }

    public function deleteAny(Authenticatable $actor): bool
    {
        return false;
    }

    protected function canManage(Authenticatable $actor): bool
    {
        $permission = $this->managePermission();

        return $permission !== null && $this->allows($actor, $permission);
    }

    protected function allows(Authenticatable $actor, Permission $permission): bool
    {
        return $actor instanceof User && $actor->is_active && $actor->checkPermissionTo($permission->value, 'web');
    }
}
