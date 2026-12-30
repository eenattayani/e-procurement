<?php

namespace App\Domain\Ordering;

use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Actions\SyncRequisitionProgress;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Collection;

/** Mengembalikan akibat persetujuan PO: komitmen anggaran dan jumlah yang dipesan. Dipakai revisi dan pembatalan. */
class OrderReversal
{
    public function __construct(private readonly SyncRequisitionProgress $progress, private readonly OrderBudget $budget) {}

    public function ensureNoReceipts(PurchaseOrder $order): void
    {
        if ($order->hasReceipts()) {
            throw new BusinessRuleException(__('PO yang sudah memiliki penerimaan tidak dapat dibatalkan atau direvisi.'));
        }
    }

    /** @return Collection<int, PurchaseRequisitionItem> Item PR yang terkunci */
    public function reverse(PurchaseOrder $order, string $reason): Collection
    {
        $prItems = $this->progress->lockAll($order->allocations()->pluck('pr_item_id'));

        foreach ($order->allocations()->get() as $allocation) {
            /** @var PurchaseRequisitionItem $item */
            $item = $prItems->get($allocation->pr_item_id);
            $item->forceFill(['ordered_quantity' => Quantity::subtract($item->ordered_quantity, $allocation->quantity)])->save();
        }

        $this->budget->release($order, $reason);

        return $prItems;
    }
}
