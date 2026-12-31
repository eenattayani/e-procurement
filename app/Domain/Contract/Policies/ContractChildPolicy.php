<?php

namespace App\Domain\Contract\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Models\ContractAmendment;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Termin, kewajiban, dan addendum mengikuti hak lihat kontraknya. Vendor hanya melihat addendum yang sudah berlaku. */
class ContractChildPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ContractsView;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record instanceof ContractAmendment) {
            if ($actor instanceof VendorUser && $record->status !== AmendmentStatus::Approved) {
                return false;
            }

            if ($actor instanceof User && $actor->is_active && app(ApprovalInbox::class)->involves($actor, $record)) {
                return true;
            }
        }

        $contract = $record?->getRelationValue('contract');

        return $contract instanceof Model && Gate::forUser($actor)->allows('view', $contract);
    }
}
