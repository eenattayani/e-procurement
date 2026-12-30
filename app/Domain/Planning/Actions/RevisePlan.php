<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use Illuminate\Support\Facades\Validator;

/** Menyalin rencana yang berlaku menjadi draft baru. Rencana lama tetap berlaku sampai revisinya disetujui. */
class RevisePlan extends PlanAction
{
    public function __construct(private readonly DocumentNumberGenerator $numbers) {}

    public function execute(User $actor, ProcurementPlan $plan, ?string $reason): ProcurementPlan
    {
        $this->authorize($actor, 'revise', $plan);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan revisi')])->validate();

        return $this->transact($actor, function () use ($actor, $plan, $reason): ProcurementPlan {
            Division::query()->lockForUpdate()->findOrFail($plan->division_id);
            $plan = $this->lock($plan);

            if ($plan->status !== PlanStatus::Active) {
                throw new BusinessRuleException(__('Hanya rencana yang berlaku yang dapat direvisi.'));
            }

            $siblings = ProcurementPlan::query()->where(['division_id' => $plan->division_id, 'fiscal_year' => $plan->fiscal_year]);

            if ((clone $siblings)->whereIn('status', [PlanStatus::Draft, PlanStatus::Submitted])->exists()) {
                throw new BusinessRuleException(__('Masih ada revisi yang belum selesai untuk rencana ini.'));
            }

            $revision = new ProcurementPlan(['fiscal_year' => $plan->fiscal_year, 'notes' => $plan->notes]);
            $revision->forceFill([
                'division_id' => $plan->division_id, 'revision' => (int) $siblings->max('revision') + 1, 'status' => PlanStatus::Draft,
                'created_by' => $actor->id, 'revision_reason' => $reason,
            ])->save();

            $plan->items()->orderBy('id')->get()->each(function (ProcurementPlanItem $item) use ($revision): void {
                $copy = $item->replicate();
                $copy->plan()->associate($revision);
                $copy->save();
            });

            Audit::record('plan.revised', $revision, properties: ['note' => $reason]);
            $revision->forceFill(['number' => $this->numbers->next(DocumentType::Plan)])->save();

            return $revision;
        });
    }
}
