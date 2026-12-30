<?php

namespace App\Domain\Sourcing\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Petugas melihat lewat izin, evaluator lewat penugasan, dan vendor lewat undangan.
 * Hak lihat paket tidak membuka isi penawaran. Itu diatur BidPolicy.
 */
class SourcingPackagePolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::SourcingView;
    }

    protected function managePermission(): Permission
    {
        return Permission::SourcingManage;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser ? $actor->is_active : parent::viewAny($actor) || $this->allows($actor, Permission::EvaluationScore);
    }

    /** @param SourcingPackage|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null) {
            return false;
        }

        if ($actor instanceof VendorUser) {
            return $this->isInvited($actor, $record);
        }

        return parent::view($actor, $record)
            || ($actor instanceof User && $actor->is_active && ($this->isMember($actor, $record) || app(ApprovalInbox::class)->involves($actor, $record)));
    }

    /** @param SourcingPackage|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record !== null && $record->status === SourcingStatus::Draft;
    }

    /** Semua langkah petugas. Status yang diizinkan diperiksa setiap Action. */
    public function manage(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $this->canManage($actor);
    }

    /** Menyatakan konflik dan menilai, hanya evaluator yang ditugaskan. */
    public function evaluate(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $actor instanceof User && $this->allows($actor, Permission::EvaluationScore) && $this->isMember($actor, $record);
    }

    /** Bertanya, menawar, dan menarik penawaran. Staf vendor juga boleh, karena merekalah yang menyiapkan penawaran. */
    public function bid(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $actor instanceof VendorUser && $this->isInvited($actor, $record);
    }

    private function isInvited(VendorUser $actor, SourcingPackage $record): bool
    {
        return $actor->is_active && $record->published_at !== null && $record->participants()->where('vendor_id', $actor->vendor_id)->exists();
    }

    private function isMember(User $actor, SourcingPackage $record): bool
    {
        return $record->members()->where('user_id', $actor->id)->exists();
    }
}
