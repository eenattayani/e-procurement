<?php

namespace App\Domain\Vendor\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Support\Policies\InternalPolicy;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Usulan blacklist tidak pernah terlihat oleh vendor. */
class VendorBlacklistPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::VendorsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::VendorsManage;
    }

    /** Mencabut keputusan yang sudah disetujui membutuhkan wewenang penyetujunya, bukan pengusulnya. */
    public function lift(Authenticatable $actor, VendorBlacklist $blacklist): bool
    {
        return $this->allows($actor, Permission::VendorsLiftBlacklist) && in_array($blacklist->status, [BlacklistStatus::Active, BlacklistStatus::Scheduled], true);
    }
}
