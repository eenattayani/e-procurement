<?php

namespace App\Domain\Sourcing\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Isi paket mengikuti hak lihat paketnya dan hanya diubah lewat Action paket.
 * Akun vendor hanya melihat baris yang memang milik vendornya, sehingga daftar peserta tidak pernah terbuka.
 */
class PackageChildPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::SourcingView;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, Permission::SourcingView) || $this->allows($actor, Permission::EvaluationScore);
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        $package = $record?->getRelationValue('package');

        if ($actor instanceof VendorUser && ! ($actor->is_active && $record instanceof BelongsToVendor && $record->ownerVendorId() === $actor->vendor_id)) {
            return false;
        }

        return $package instanceof Model && Gate::forUser($actor)->allows('view', $package);
    }

    /** Menjawab klarifikasi, hanya vendor yang ditanya. */
    public function answer(Authenticatable $actor, Model $record): bool
    {
        return $actor instanceof VendorUser && $this->view($actor, $record);
    }
}
