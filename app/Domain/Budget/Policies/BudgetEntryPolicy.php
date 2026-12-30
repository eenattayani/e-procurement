<?php

namespace App\Domain\Budget\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Budget\Models\BudgetEntry;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Mutasi mengikuti hak lihat anggarannya dan tidak pernah diubah. */
class BudgetEntryPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::BudgetsViewAll;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, Permission::BudgetsView) || $this->allows($actor, Permission::BudgetsViewAll);
    }

    /** @param BudgetEntry|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $record !== null && $record->budget !== null && Gate::forUser($actor)->allows('view', $record->budget);
    }
}
