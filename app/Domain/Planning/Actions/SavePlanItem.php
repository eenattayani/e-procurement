<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanItemRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SavePlanItem extends PlanAction
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, ProcurementPlan $plan, array $data, ?ProcurementPlanItem $item = null): ProcurementPlanItem
    {
        $this->authorize($actor, 'update', $plan);
        $validated = Validator::make($data, PlanItemRules::rules(), attributes: PlanItemRules::attributes())->validate();

        return $this->transact($actor, function () use ($plan, $validated, $item): ProcurementPlanItem {
            $plan = $this->lockDraft($plan);
            $item = $item === null
                ? $plan->items()->make()->forceFill(['lineage' => (string) Str::ulid()])
                : $plan->items()->lockForUpdate()->findOrFail($item->id);

            $item->fill($validated);

            // Kategori atau sumber yang berubah tidak lagi cocok dengan pos anggaran lama.
            if ($item->isDirty(['category_id', 'funding_source'])) {
                $item->forceFill(['budget_id' => null]);
            }

            $item->save();

            return $item;
        });
    }
}
