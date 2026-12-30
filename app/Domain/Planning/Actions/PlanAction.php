<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Requisition\RequisitionUsage;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;

abstract class PlanAction extends Action
{
    protected function module(): Module
    {
        return Module::Planning;
    }

    protected function lock(ProcurementPlan $plan): ProcurementPlan
    {
        return ProcurementPlan::query()->lockForUpdate()->findOrFail($plan->id);
    }

    protected function lockDraft(ProcurementPlan $plan): ProcurementPlan
    {
        $plan = $this->lock($plan);

        if ($plan->status !== PlanStatus::Draft) {
            throw new BusinessRuleException(__('Rencana berstatus :status tidak dapat diubah. Buat revisi bila perlu.', ['status' => $plan->status->label()]));
        }

        return $plan;
    }

    /** @param array<string, mixed> $properties */
    protected function transition(ProcurementPlan $plan, PlanStatus $to, string $event, array $properties = []): void
    {
        $from = $plan->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status rencana tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $plan->forceFill(['status' => $to])->save();
        Audit::record($event, $plan, ['status' => $from->value], ['status' => $to->value], $properties);
    }

    /** Item yang sudah dipakai PR tidak boleh hilang dari revisi, karena realisasinya akan ikut hilang. */
    protected function ensureUsedItemsRemain(ProcurementPlan $plan): void
    {
        $previous = ProcurementPlan::query()
            ->where(['fiscal_year' => $plan->fiscal_year, 'division_id' => $plan->division_id, 'status' => PlanStatus::Active])
            ->whereKeyNot($plan->id)->first();

        if ($previous === null) {
            return;
        }

        $kept = $plan->items()->pluck('lineage');
        $removed = $previous->items()->whereNotIn('lineage', $kept)->pluck('name', 'lineage');
        $used = $removed->only(app(RequisitionUsage::class)->usedLineages($removed->keys()->all()));

        if ($used->isNotEmpty()) {
            throw new BusinessRuleException(__('Item yang sudah dipakai PR harus tetap ada di revisi: :items.', ['items' => $used->implode(', ')]));
        }
    }
}
