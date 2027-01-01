<?php

namespace App\Domain\Requisition;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use Illuminate\Database\Eloquent\Builder;

/** Pemakaian rencana oleh PR, dihitung lintas revisi lewat lineage. */
class RequisitionUsage
{
    /**
     * @param  list<string>  $lineages
     * @return list<string> Lineage yang sudah dirujuk PR yang diajukan atau disetujui
     */
    public function usedLineages(array $lineages): array
    {
        return $this->query([RequisitionStatus::Submitted, RequisitionStatus::Revision, ...RequisitionStatus::consuming()])
            ->whereIn('procurement_plan_items.lineage', $lineages)
            ->distinct()->pluck('procurement_plan_items.lineage')->all();
    }

    /**
     * Subquery nilai PR yang disetujui untuk setiap baris `procurement_plan_items` di query luar.
     *
     * @return Builder<PurchaseRequisitionItem>
     */
    public function approvedTotal(): Builder
    {
        return PurchaseRequisitionItem::query()
            ->join('procurement_plan_items as used_items', 'used_items.id', '=', 'purchase_requisition_items.plan_item_id')
            ->join('purchase_requisitions', 'purchase_requisitions.id', '=', 'purchase_requisition_items.requisition_id')
            ->whereIn('purchase_requisitions.status', RequisitionStatus::consuming())
            ->whereColumn('used_items.lineage', 'procurement_plan_items.lineage')
            ->selectRaw('COALESCE(SUM(purchase_requisition_items.estimated_total - purchase_requisition_items.closed_amount), 0)');
    }

    /**
     * Subquery nilai PO yang disetujui untuk setiap baris `procurement_plan_items` di query luar.
     *
     * @return Builder<PurchaseOrderAllocation>
     */
    public function orderedTotal(): Builder
    {
        return PurchaseOrderAllocation::query()->active()
            ->join('purchase_requisition_items as ordered_items', 'ordered_items.id', '=', 'purchase_order_item_allocations.pr_item_id')
            ->join('procurement_plan_items as used_items', 'used_items.id', '=', 'ordered_items.plan_item_id')
            ->whereIn('purchase_orders.status', OrderStatus::committing())
            ->whereColumn('used_items.lineage', 'procurement_plan_items.lineage')
            ->select([])->selectRaw('COALESCE(SUM(purchase_order_item_allocations.amount), 0)');
    }

    /**
     * @param  list<RequisitionStatus>  $statuses
     * @return Builder<PurchaseRequisitionItem>
     */
    private function query(array $statuses): Builder
    {
        return PurchaseRequisitionItem::query()
            ->join('procurement_plan_items', 'procurement_plan_items.id', '=', 'purchase_requisition_items.plan_item_id')
            ->join('purchase_requisitions', 'purchase_requisitions.id', '=', 'purchase_requisition_items.requisition_id')
            ->whereIn('purchase_requisitions.status', $statuses);
    }
}
