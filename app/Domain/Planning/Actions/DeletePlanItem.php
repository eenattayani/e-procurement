<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;

class DeletePlanItem extends PlanAction
{
    public function execute(User $actor, ProcurementPlan $plan, ProcurementPlanItem $item): void
    {
        $this->authorize($actor, 'update', $plan);

        $this->transact($actor, function () use ($plan, $item): void {
            $plan = $this->lockDraft($plan);
            $plan->items()->lockForUpdate()->findOrFail($item->id)->delete();
            $this->ensureUsedItemsRemain($plan);
        });
    }
}
