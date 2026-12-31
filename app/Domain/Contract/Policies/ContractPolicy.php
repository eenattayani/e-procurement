<?php

namespace App\Domain\Contract\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Vendor hanya melihat kontrak miliknya yang pernah berlaku. */
class ContractPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ContractsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::ContractsManage;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser ? $actor->is_active : parent::viewAny($actor);
    }

    /** @param Contract|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null) {
            return false;
        }

        if ($actor instanceof VendorUser) {
            return $actor->is_active && $record->vendor_id === $actor->vendor_id && $record->activated_at !== null;
        }

        return parent::view($actor, $record) || ($actor instanceof User && $actor->is_active && app(ApprovalInbox::class)->involves($actor, $record));
    }

    /** @param Contract|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record !== null && $record->status === ContractStatus::Draft;
    }

    /** Dokumen, addendum, kewajiban, jaminan, dan penyelesaian. Status yang diizinkan diperiksa setiap Action. */
    public function manage(Authenticatable $actor, Contract $record): bool
    {
        return $this->canManage($actor);
    }

    public function terminate(Authenticatable $actor, Contract $record): bool
    {
        return $this->allows($actor, Permission::ContractsTerminate);
    }
}
