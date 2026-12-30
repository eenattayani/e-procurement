<?php

namespace App\Domain\Planning;

use App\Domain\Administration\Models\User;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rencana yang berlaku dibandingkan dengan PR yang disetujui. Nilai PO dan invoice menyusul bersama modulnya.
 */
class PlanRealization
{
    /** @return Builder<ProcurementPlanItem> Item dari rencana yang berlaku dan boleh dilihat pengguna ini */
    public function items(User $user): Builder
    {
        return ProcurementPlanItem::query()->whereHas('plan', fn (Builder $plan) => $plan->where('status', PlanStatus::Active)
            ->whereIn('id', ProcurementPlan::query()->visibleTo($user)->select('id')));
    }

    /**
     * Rencana menurut bulan jadwalnya, PR menurut bulan dibutuhkannya.
     *
     * @return list<array{month: string, planned: Money, approved: Money, unplanned: Money, difference: Money}>
     */
    public function monthly(User $user, int $year, ?int $divisionId = null, ?int $categoryId = null): array
    {
        $planned = $this->items($user)
            ->whereHas('plan', fn (Builder $plan) => $plan->where('fiscal_year', $year)->when($divisionId, fn (Builder $q) => $q->where('division_id', $divisionId)))
            ->when($categoryId, fn (Builder $query) => $query->where('category_id', $categoryId))
            ->groupBy('planned_month')->selectRaw('planned_month as month, SUM(estimated_amount) as total')
            ->toBase()->pluck('total', 'month');

        $used = PurchaseRequisitionItem::query()
            ->whereHas('requisition', fn (Builder $requisition) => $requisition->whereIn('status', RequisitionStatus::consuming())
                ->whereIn('division_id', ProcurementPlan::divisionsVisibleTo($user))
                ->when($divisionId, fn (Builder $q) => $q->where('division_id', $divisionId))
                ->whereBetween('needed_at', ["{$year}-01-01", "{$year}-12-31"]))
            ->when($categoryId, fn (Builder $query) => $query->where('category_id', $categoryId))
            ->join('purchase_requisitions', 'purchase_requisitions.id', '=', 'purchase_requisition_items.requisition_id')
            ->groupByRaw('MONTH(purchase_requisitions.needed_at), purchase_requisition_items.plan_item_id IS NULL')
            ->selectRaw('MONTH(purchase_requisitions.needed_at) as month, purchase_requisition_items.plan_item_id IS NULL as is_unplanned, SUM(purchase_requisition_items.estimated_total) as total')
            ->toBase()->get();

        $rows = [];

        foreach (ProcurementPlanItem::months() as $number => $name) {
            $plan = Money::of((string) ($planned[$number] ?? '0'));
            $sum = fn (bool $unplanned): Money => Money::of((string) ($used->first(fn (object $row): bool => (int) $row->month === $number && (bool) $row->is_unplanned === $unplanned)->total ?? '0'));

            $rows[] = ['month' => $name, 'planned' => $plan, 'approved' => $sum(false), 'unplanned' => $sum(true), 'difference' => $plan->subtract($sum(false))->subtract($sum(true))];
        }

        return $rows;
    }
}
