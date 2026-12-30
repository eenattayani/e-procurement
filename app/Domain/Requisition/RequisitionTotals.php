<?php

namespace App\Domain\Requisition;

use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\Money\Money;
use Illuminate\Support\Collection;

/** Estimasi selalu dihitung di server. Pajak dibulatkan per dokumen, lalu dibagi ke baris tanpa selisih (PRD 4.4). */
class RequisitionTotals
{
    /** @param Collection<int, PurchaseRequisitionItem> $items */
    public function apply(PurchaseRequisition $requisition, Collection $items): void
    {
        $base = $tax = Money::zero();

        foreach ($items as $item) {
            $subtotal = Money::of($item->estimated_price)->multiply($item->quantity);
            $base = $base->add($subtotal);

            // Pajak baris adalah kenaikan pajak kumulatif, sehingga jumlahnya selalu sama dengan pajak dokumen.
            $cumulative = $this->tax($requisition, $base);
            $lineTax = $cumulative->subtract($tax);
            $tax = $cumulative;

            $item->forceFill([
                'estimated_subtotal' => $subtotal->amount, 'estimated_tax' => $lineTax->amount, 'estimated_total' => $subtotal->add($lineTax)->amount,
            ]);
        }

        $requisition->forceFill(['estimated_subtotal' => $base->amount, 'estimated_tax' => $tax->amount, 'estimated_total' => $base->add($tax)->amount]);
    }

    private function tax(PurchaseRequisition $requisition, Money $base): Money
    {
        return $requisition->tax_rate === null
            ? Money::zero()
            : $base->taxed($requisition->tax_rate, (int) $requisition->tax_base_numerator, (int) $requisition->tax_base_denominator);
    }
}
