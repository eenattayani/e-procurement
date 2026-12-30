<?php

namespace App\Domain\Vendor\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class VendorPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::VendorsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::VendorsManage;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $actor instanceof VendorUser
            ? $this->owns($actor, $record)
            : parent::view($actor, $record);
    }

    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $actor instanceof VendorUser
            ? $this->owns($actor, $record) && $actor->role === VendorUserRole::Owner
            : parent::update($actor, $record);
    }

    private function owns(VendorUser $actor, ?Model $record): bool
    {
        return $actor->is_active && $record instanceof Vendor && $actor->vendor_id === $record->id;
    }
}
