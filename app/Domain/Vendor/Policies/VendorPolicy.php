<?php

namespace App\Domain\Vendor\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Foundation\Auth\User as Authenticatable;

class VendorPolicy extends VendorOwnedPolicy
{
    /** Akun vendor membuka profilnya sendiri, bukan daftar vendor. */
    public function viewAny(Authenticatable $actor): bool
    {
        return ! $actor instanceof VendorUser && parent::viewAny($actor);
    }

    /** Vendor baru dari luar hanya lewat registrasi. */
    public function create(Authenticatable $actor): bool
    {
        return ! $actor instanceof VendorUser && parent::create($actor);
    }

    /** Memeriksa pengajuan, mengaktifkan, dan mengatur AVL. */
    public function verify(Authenticatable $actor, Vendor $vendor): bool
    {
        return $this->allows($actor, Permission::VendorsVerify);
    }

    /** Menonaktifkan dan mengusulkan blacklist. */
    public function restrict(Authenticatable $actor, Vendor $vendor): bool
    {
        return $this->canManage($actor);
    }
}
