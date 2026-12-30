<?php

namespace App\Domain\Ordering;

use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Support\Money\Money;
use Illuminate\Support\Collection;

/** Nilai PO selalu dihitung di server. Pajak dibulatkan per dokumen, lalu dibagi ke baris tanpa selisih (PRD 4.4). */
class OrderTotals
{
    /**
     * @param  Collection<int, PurchaseOrderItem>  $items
     * @param  Tax|null  $tax  Pajak penambah. PPh dicatat terpisah dan tidak mengubah total.
     */
    public function apply(PurchaseOrder $order, Collection $items, ?Tax $tax): void
    {
        $gross = $discount = $base = $taxTotal = Money::zero();

        foreach ($items as $item) {
            $lineGross = Money::of($item->unit_price)->multiply($item->quantity);
            $lineTotal = $lineGross->subtract(Money::of($item->discount));
            $gross = $gross->add($lineGross);
            $discount = $discount->add(Money::of($item->discount));
            $base = $base->add($lineTotal);

            // Pajak baris adalah kenaikan pajak kumulatif, sehingga jumlahnya selalu sama dengan pajak dokumen.
            $cumulative = $tax?->amountFor($base) ?? Money::zero();
            $item->forceFill(['line_total' => $lineTotal->amount, 'tax_amount' => $cumulative->subtract($taxTotal)->amount]);
            $taxTotal = $cumulative;
        }

        $order->forceFill([
            'subtotal' => $gross->amount, 'discount' => $discount->amount, 'tax_base' => $base->amount, 'tax_total' => $taxTotal->amount, 'total' => $base->add($taxTotal)->amount,
        ]);
    }
}
