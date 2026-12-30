<?php

namespace App\Domain\Vendor\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class VendorBankAccountPolicy extends VendorOwnedPolicy
{
    /** Nomor lengkap dan bukti rekening. Daftar rekening bernomor samar cukup dengan izin lihat vendor. */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $actor instanceof VendorUser
            ? $this->owns($actor, $record)
            : $this->allows($actor, Permission::VendorsViewBank) || $this->allows($actor, Permission::VendorsVerifyBank);
    }

    public function review(Authenticatable $actor, VendorBankAccount $account): bool
    {
        return $this->allows($actor, Permission::VendorsVerifyBank)
            && ! ($account->submitted_by_type === $actor->getMorphClass() && $account->submitted_by_id === $actor->getKey());
    }
}
