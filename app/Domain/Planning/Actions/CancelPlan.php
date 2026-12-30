<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use Illuminate\Support\Facades\Validator;

/** Hanya untuk draft. Rencana yang berlaku diganti lewat revisi. */
class CancelPlan extends PlanAction
{
    public function execute(User $actor, ProcurementPlan $plan, ?string $reason): ProcurementPlan
    {
        $this->authorize($actor, 'cancel', $plan);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($plan, $reason): ProcurementPlan {
            $plan = $this->lock($plan);
            $this->transition($plan, PlanStatus::Cancelled, 'plan.cancelled', ['note' => $reason]);

            return $plan;
        });
    }
}
