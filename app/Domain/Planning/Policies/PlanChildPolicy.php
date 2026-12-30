<?php

namespace App\Domain\Planning\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Planning\Models\ImportBatch;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Item dan hasil impor mengikuti hak atas rencananya. */
class PlanChildPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::PlansView;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, Permission::PlansView) || $this->allows($actor, Permission::PlansViewAll);
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->onPlan($actor, 'view', $record);
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->allows($actor, Permission::PlansManage);
    }

    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $record instanceof ProcurementPlanItem && $this->onPlan($actor, 'update', $record);
    }

    public function delete(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->update($actor, $record);
    }

    private function onPlan(Authenticatable $actor, string $ability, ?Model $record): bool
    {
        $plan = match (true) {
            $record instanceof ProcurementPlanItem => $record->plan,
            $record instanceof ImportBatch => $record->target,
            default => null,
        };

        return $plan !== null && Gate::forUser($actor)->allows($ability, $plan);
    }
}
