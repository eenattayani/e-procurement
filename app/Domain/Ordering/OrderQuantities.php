<?php

namespace App\Domain\Ordering;

use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Sourcing\Models\SourcingItemSource;
use App\Domain\Sourcing\SourcingAllocation;
use App\Support\Money\Quantity;

/** Sisa yang masih boleh dipesan. Semua PO yang tidak dibatalkan ikut dihitung, termasuk draft (M10). */
class OrderQuantities
{
    public function __construct(private readonly SourcingAllocation $sourcing) {}

    /** Sisa item PR untuk pembelian langsung, di luar jumlah yang sedang atau sudah lewat RFQ. */
    public function direct(PurchaseRequisitionItem $item, ?int $exceptOrderId = null): string
    {
        $ordered = (string) PurchaseOrderAllocation::query()->active($exceptOrderId)->where('pr_item_id', $item->id)
            ->whereNull('purchase_order_items.award_item_id')->lockForUpdate()->sum('purchase_order_item_allocations.quantity');

        return Quantity::subtract(Quantity::subtract($item->neededQuantity(), $item->sourced_quantity), $ordered);
    }

    /** @return array<int, string> Sisa per item PR sumber, berindeks ID item PR */
    public function awarded(AwardItem $line, ?int $exceptOrderId = null): array
    {
        return SourcingItemSource::query()->where('sourcing_item_id', $line->sourcing_item_id)->orderBy('id')->get()
            ->mapWithKeys(fn (SourcingItemSource $source): array => [$source->pr_item_id => $this->sourcing->remaining($source, $exceptOrderId)])->all();
    }

    public function awardedTotal(AwardItem $line, ?int $exceptOrderId = null): string
    {
        return array_reduce($this->awarded($line, $exceptOrderId), Quantity::add(...), '0');
    }
}
