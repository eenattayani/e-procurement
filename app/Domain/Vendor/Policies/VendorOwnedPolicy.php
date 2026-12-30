<?php

namespace App\Domain\Vendor\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Akun vendor hanya melihat data vendornya sendiri. Hanya akun owner yang boleh mengubah. */
abstract class VendorOwnedPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::VendorsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::VendorsManage;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser ? $actor->is_active : parent::viewAny($actor);
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $actor instanceof VendorUser ? $this->owns($actor, $record) : parent::view($actor, $record);
    }

    public function create(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser ? $this->isOwner($actor) : parent::create($actor);
    }

    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $actor instanceof VendorUser
            ? $this->isOwner($actor) && $this->owns($actor, $record)
            : parent::update($actor, $record);
    }

    protected function owns(VendorUser $actor, ?Model $record): bool
    {
        return $actor->is_active && $record instanceof BelongsToVendor && $record->ownerVendorId() === $actor->vendor_id;
    }

    private function isOwner(VendorUser $actor): bool
    {
        return $actor->is_active && $actor->role === VendorUserRole::Owner;
    }
}
