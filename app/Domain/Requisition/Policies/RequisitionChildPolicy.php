<?php

namespace App\Domain\Requisition\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Item dan usulan metode mengikuti hak lihat PR-nya, dan hanya diubah lewat Action PR. */
class RequisitionChildPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::RequisitionsViewAll;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, Permission::RequisitionsView) || $this->allows($actor, Permission::RequisitionsViewAll);
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        $requisition = $record?->getRelationValue('requisition');

        return $requisition instanceof Model && Gate::forUser($actor)->allows('view', $requisition);
    }
}
