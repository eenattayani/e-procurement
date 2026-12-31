<?php

namespace App\Domain\Invoicing;

use App\Domain\Budget\BudgetLedger;
use App\Domain\Budget\Enums\BudgetEntryType;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;

/** Memindahkan nilai invoice yang disetujui dari komitmen ke realisasi pada anggaran asal PR-nya (PRD 4.3). */
class InvoiceBudget
{
    public function __construct(private readonly BudgetLedger $ledger, private readonly Settings $settings) {}

    public function realize(Invoice $invoice, PurchaseOrder $order): void
    {
        $allocations = $order->allocations()->orderBy('id')->lockForUpdate()->get()->groupBy('po_item_id');
        $this->ledger->lock($allocations->flatten()->pluck('budget_id'));
        $allowOverrun = $this->settings->string('budget.overrun_policy') === 'warn';

        foreach ($invoice->items()->get() as $item) {
            $rows = $allocations[$item->po_item_id];
            $quantity = $item->quantity;
            $total = $left = Money::of($item->line_total)->add(Money::of($item->tax_amount));

            foreach ($rows as $allocation) {
                $capacity = Quantity::subtract($allocation->quantity, $allocation->invoiced_quantity);
                // Kelebihan yang disetujui dibebankan ke alokasi terakhir.
                $taken = $allocation->is($rows->last()) ? $quantity : Quantity::min($quantity, $capacity);

                if (Quantity::compare($taken, '0') <= 0) {
                    continue;
                }

                $quantity = Quantity::subtract($quantity, $taken);
                $amount = Quantity::compare($quantity, '0') === 0 ? $left : $total->portion($taken, $item->quantity);
                $left = $left->subtract($amount);
                $this->post($invoice, $allocation, $taken, $amount, $allowOverrun);
            }
        }
    }

    private function post(Invoice $invoice, PurchaseOrderAllocation $allocation, string $quantity, Money $amount, bool $allowOverrun): void
    {
        $invoiced = Quantity::add($allocation->invoiced_quantity, $quantity);
        $committed = Money::of($allocation->committed_amount);
        $share = Money::of($allocation->amount)->portion($quantity, $allocation->quantity);
        // Tagihan yang menghabiskan alokasi melepas sisa komitmennya, sehingga tidak ada selisih pembulatan yang tertinggal.
        $release = Quantity::compare($invoiced, $allocation->quantity) >= 0 || $share->compare($committed) > 0 ? $committed : $share;

        $this->ledger->post(
            $allocation->budget_id, BudgetEntryType::Realize, ['committed' => Money::zero()->subtract($release), 'realized' => $amount], $invoice,
            "invoice_realize:{$invoice->id}:{$allocation->id}", $allocation->id, $invoice->number, $allowOverrun,
        );
        $allocation->forceFill([
            'invoiced_quantity' => $invoiced, 'committed_amount' => $committed->subtract($release)->amount, 'realized_amount' => Money::of($allocation->realized_amount)->add($amount)->amount,
        ])->save();
    }
}
