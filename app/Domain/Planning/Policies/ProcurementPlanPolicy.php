<?php

namespace App\Domain\Planning\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Support\Policies\DivisionScopedPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class ProcurementPlanPolicy extends DivisionScopedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::PlansView;
    }

    protected function viewAllPermission(): Permission
    {
        return Permission::PlansViewAll;
    }

    protected function managePermission(): Permission
    {
        return Permission::PlansManage;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return parent::view($actor, $record)
            || ($record !== null && $actor instanceof User && $actor->is_active && app(ApprovalInbox::class)->involves($actor, $record));
    }

    /**
     * Hanya penyusunnya, agar kepala divisi tidak menyetujui isi yang ia ubah sendiri.
     *
     * @param  ProcurementPlan|null  $record
     */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record !== null
            && $record->status === PlanStatus::Draft && $record->created_by === $actor->getKey();
    }

    public function cancel(Authenticatable $actor, ProcurementPlan $record): bool
    {
        return $this->canManage($actor) && $record->status === PlanStatus::Draft && $this->isOwnDivision($actor, $record);
    }

    public function revise(Authenticatable $actor, ProcurementPlan $record): bool
    {
        return $this->canManage($actor) && $record->status === PlanStatus::Active && $this->isOwnDivision($actor, $record);
    }

    public function allocate(Authenticatable $actor, ProcurementPlan $record): bool
    {
        return $this->allows($actor, Permission::BudgetsManage) && $record->status === PlanStatus::Active;
    }
}
