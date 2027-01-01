<?php

namespace App\Domain\Planning;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rencana yang berlaku dibandingkan dengan PR yang disetujui. PO dan invoice yang disetujui ditampilkan sebagai pembanding dan tidak mengurangi selisih dua kali.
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
     * Rencana menurut bulan jadwalnya. PR dan PO menurut bulan PR-nya dibutuhkan.
     *
     * @return list<array{month: string, planned: Money, approved: Money, unplanned: Money, ordered: Money, realized: Money, difference: Money}>
     */
    public function monthly(User $user, int $year, ?int $divisionId = null, ?int $categoryId = null): array
    {
        $categoryIds = $categoryId === null ? null : Category::withDescendants($categoryId);
        $planned = $this->items($user)
            ->whereHas('plan', fn (Builder $plan) => $plan->where('fiscal_year', $year)->when($divisionId, fn (Builder $q) => $q->where('division_id', $divisionId)))
            ->when($categoryIds !== null, fn (Builder $query) => $query->whereIn('category_id', $categoryIds ?? []))
            ->groupBy('planned_month')->selectRaw('planned_month as month, SUM(estimated_amount) as total')
            ->toBase()->pluck('total', 'month');

        $used = PurchaseRequisitionItem::query()
            ->whereHas('requisition', fn (Builder $requisition) => $requisition->whereIn('status', RequisitionStatus::consuming())
                ->whereIn('division_id', ProcurementPlan::divisionsVisibleTo($user))
                ->when($divisionId, fn (Builder $q) => $q->where('division_id', $divisionId))
                ->whereBetween('needed_at', ["{$year}-01-01", "{$year}-12-31"]))
            ->when($categoryIds !== null, fn (Builder $query) => $query->whereIn('category_id', $categoryIds ?? []))
            ->join('purchase_requisitions', 'purchase_requisitions.id', '=', 'purchase_requisition_items.requisition_id')
            ->groupByRaw('MONTH(purchase_requisitions.needed_at), purchase_requisition_items.plan_item_id IS NULL')
            ->selectRaw('MONTH(purchase_requisitions.needed_at) as month, purchase_requisition_items.plan_item_id IS NULL as is_unplanned, SUM(purchase_requisition_items.estimated_total - purchase_requisition_items.closed_amount) as total')
            ->toBase()->get();

        $orders = PurchaseOrderAllocation::query()->active()
            ->join('purchase_requisition_items', 'purchase_requisition_items.id', '=', 'purchase_order_item_allocations.pr_item_id')
            ->join('purchase_requisitions', 'purchase_requisitions.id', '=', 'purchase_requisition_items.requisition_id')
            ->whereIn('purchase_orders.status', OrderStatus::committing())
            ->whereIn('purchase_requisitions.division_id', ProcurementPlan::divisionsVisibleTo($user))
            ->when($divisionId, fn (Builder $query) => $query->where('purchase_requisitions.division_id', $divisionId))
            ->when($categoryIds !== null, fn (Builder $query) => $query->whereIn('purchase_requisition_items.category_id', $categoryIds ?? []))
            ->whereBetween('purchase_requisitions.needed_at', ["{$year}-01-01", "{$year}-12-31"])
            ->groupByRaw('MONTH(purchase_requisitions.needed_at)')
            ->select([])->selectRaw('MONTH(purchase_requisitions.needed_at) as month, SUM(purchase_order_item_allocations.amount) as ordered, SUM(purchase_order_item_allocations.realized_amount) as realized')
            ->toBase()->get()->keyBy('month');

        $rows = [];

        foreach (ProcurementPlanItem::months() as $number => $name) {
            $plan = Money::of((string) ($planned[$number] ?? '0'));
            $sum = fn (bool $unplanned): Money => Money::of((string) ($used->first(fn (object $row): bool => (int) $row->month === $number && (bool) $row->is_unplanned === $unplanned)->total ?? '0'));

            $rows[] = ['month' => $name, 'planned' => $plan, 'approved' => $sum(false), 'unplanned' => $sum(true), 'ordered' => Money::of((string) ($orders[$number]->ordered ?? '0')), 'realized' => Money::of((string) ($orders[$number]->realized ?? '0')), 'difference' => $plan->subtract($sum(false))->subtract($sum(true))];
        }

        return $rows;
    }
}
