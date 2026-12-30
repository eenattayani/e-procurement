<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Support\Exceptions\BusinessRuleException;

class SubmitPlan extends PlanAction
{
    public function __construct(private readonly SubmitForApproval $submit) {}

    public function execute(User $actor, ProcurementPlan $plan): ProcurementPlan
    {
        $this->authorize($actor, 'update', $plan);

        return $this->transact($actor, function () use ($actor, $plan): ProcurementPlan {
            $plan = $this->lock($plan);
            $this->transition($plan, PlanStatus::Submitted, 'plan.submitted');

            if ($plan->items()->doesntExist()) {
                throw new BusinessRuleException(__('Tambahkan minimal satu item sebelum mengajukan rencana.'));
            }

            $this->ensureUsedItemsRemain($plan);
            $plan->forceFill(['submitted_at' => now()])->save();
            $this->submit->execute($actor, $plan);

            return $plan;
        });
    }
}
