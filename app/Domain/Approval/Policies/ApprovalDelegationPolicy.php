<?php

namespace App\Domain\Approval\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Setiap akun internal mengelola delegasinya sendiri. */
class ApprovalDelegationPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ApprovalsViewAll;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->isStaff($actor);
    }

    /** @param ApprovalDelegation|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->isStaff($actor) && $record !== null
            && (in_array($actor->getKey(), [$record->delegator_id, $record->delegate_id], true) || $this->allows($actor, Permission::ApprovalsViewAll));
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->isStaff($actor);
    }

    /** @param ApprovalDelegation|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->isStaff($actor) && $record !== null && $record->delegator_id === $actor->getKey();
    }

    private function isStaff(Authenticatable $actor): bool
    {
        return $actor instanceof User && $actor->is_active;
    }
}
