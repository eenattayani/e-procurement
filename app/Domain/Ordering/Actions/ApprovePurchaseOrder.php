<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Contract\ContractCeiling;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderVersion;
use App\Domain\Ordering\OrderBudget;
use App\Domain\Ordering\OrderSnapshot;
use App\Domain\Requisition\Actions\SyncRequisitionProgress;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;

/** Dijalankan mesin approval setelah tingkat terakhir setuju. Kelayakan vendor, sisa PR, dan anggaran diperiksa lagi (K-26). */
class ApprovePurchaseOrder extends OrderAction
{
    public function __construct(
        private readonly AuditContext $context,
        private readonly VendorEligibility $eligibility,
        private readonly ContractCeiling $contracts,
        private readonly SyncRequisitionProgress $progress,
        private readonly OrderBudget $budget,
        private readonly OrderSnapshot $snapshot,
    ) {}

    public function execute(ApprovalRequest $request, PurchaseOrder $order): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($order)) {
            throw new BusinessRuleException(__('PO belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($order): void {
            $this->eligibility->ensureEligible($order->vendor()->firstOrFail());
            $this->contracts->ensureAllowed($order);
            $prItems = $this->progress->lockAll($order->allocations()->pluck('pr_item_id'));
            $this->budget->commit($order, $prItems);

            foreach ($order->allocations()->get() as $allocation) {
                /** @var PurchaseRequisitionItem $item */
                $item = $prItems->get($allocation->pr_item_id);
                $ordered = Quantity::add($item->ordered_quantity, $allocation->quantity);

                if (Quantity::compare($ordered, $item->neededQuantity()) > 0) {
                    throw new BusinessRuleException(__('Jumlah ":item" melebihi sisa PR.', ['item' => $item->description]));
                }

                $item->forceFill(['ordered_quantity' => $ordered])->save();
            }

            $order->forceFill(['approved_at' => now()]);
            $this->transition($order, OrderStatus::Approved, 'order.approved');
            $order->versions()->save((new PurchaseOrderVersion)->forceFill([
                'version' => $order->version, 'snapshot' => $this->snapshot->build($order), 'reason' => $order->revision_reason, 'approved_at' => $order->approved_at,
            ]));
            $this->progress->execute($prItems, $order->number);
        });
    }
}
