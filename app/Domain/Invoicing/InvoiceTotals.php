<?php

namespace App\Domain\Invoicing;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Nilai invoice selalu dihitung server. Diskon mengikuti PO sebanding jumlahnya, dan tarif pajak memakai salinan pada PO.
 * Invoice yang menghabiskan PO mengambil sisanya, sehingga jumlah semua invoice sama dengan nilai PO (K-23).
 */
class InvoiceTotals
{
    /** @param Collection<int, InvoiceItem> $items Jumlah dan harga sudah terisi */
    public function apply(Invoice $invoice, PurchaseOrder $order, Collection $items): void
    {
        $lines = $order->items()->get()->keyBy('id');
        $others = InvoiceItem::query()->whereHas('invoice', fn (Builder $query) => $query->where('purchase_order_id', $order->id)
            ->whereNotIn('status', [InvoiceStatus::Draft, InvoiceStatus::Rejected])->when($invoice->id, fn (Builder $other, int $id) => $other->whereKeyNot($id)))->get();
        $followsOrder = $others->toBase()->concat($items)->every(fn (InvoiceItem $item): bool => Money::of($item->unit_price)->equals(Money::of($lines[$item->po_item_id]->unit_price)));
        $billed = $others->groupBy('po_item_id')->map(fn ($rows): string => $rows->reduce(fn (string $sum, InvoiceItem $row): string => Quantity::add($sum, $row->quantity), '0'));

        $discount = $base = Money::zero();
        $items = $items->sortBy('po_item_id')->values();

        foreach ($items as $item) {
            /** @var PurchaseOrderItem $line */
            $line = $lines[$item->po_item_id];
            $isLast = $followsOrder && Quantity::compare(Quantity::add($billed[$line->id] ?? '0', $item->quantity), $line->quantity) === 0;
            $previous = $others->where('po_item_id', $line->id);
            $lineDiscount = $isLast ? $this->rest($line->discount, $previous, 'discount') : Money::of($line->discount)->portion($item->quantity, $line->quantity);
            $lineTotal = $isLast ? $this->rest($line->line_total, $previous, 'line_total') : Money::of($item->unit_price)->multiply($item->quantity)->subtract($lineDiscount);
            $lineTotal = $lineTotal->isNegative() ? Money::zero() : $lineTotal;
            $item->forceFill(['discount' => $lineDiscount->amount, 'line_total' => $lineTotal->amount]);
            $discount = $discount->add($lineDiscount);
            $base = $base->add($lineTotal);
        }

        $addition = $order->taxes()->where('kind', TaxKind::Addition)->first();
        $finishes = $followsOrder && $lines->every(fn (PurchaseOrderItem $line): bool => Quantity::compare(Quantity::add($billed[$line->id] ?? '0', $items->firstWhere('po_item_id', $line->id)->quantity ?? '0'), $line->quantity) === 0);
        $tax = $this->tax($order, $invoice, $addition, $base, $finishes);
        $this->spreadTax($items, $addition, $tax);

        $invoice->forceFill([
            'subtotal' => $base->add($discount)->amount, 'discount' => $discount->amount, 'tax_base' => $base->amount, 'tax_total' => $tax->amount, 'total' => $base->add($tax)->amount,
        ]);
    }

    /** @param iterable<DocumentTax> $taxes Salinan tarif PO, atau PPh pilihan Finance */
    public function storeTaxes(Invoice $invoice, iterable $taxes): void
    {
        $base = Money::of($invoice->tax_base);
        $withholding = Money::zero();
        $rows = [];

        foreach ($taxes as $tax) {
            $amount = $tax->kind === TaxKind::Addition ? Money::of($invoice->tax_total) : $tax->amountFor($base);
            $withholding = $tax->kind === TaxKind::Withholding ? $withholding->add($amount) : $withholding;
            $rows[] = (new DocumentTax)->forceFill([
                ...$tax->only(['tax_id', 'code', 'name', 'kind', 'rate', 'base_numerator', 'base_denominator']), 'base_amount' => $base->amount, 'tax_amount' => $amount->amount,
            ]);
        }

        $invoice->taxes()->delete();
        $invoice->taxes()->saveMany($rows);
        $invoice->forceFill(['withholding_total' => $withholding->amount, 'payable' => Money::of($invoice->total)->subtract($withholding)->amount])->save();
    }

    private function tax(PurchaseOrder $order, Invoice $invoice, ?DocumentTax $addition, Money $base, bool $finishes): Money
    {
        if ($addition === null) {
            return Money::zero();
        }

        if ($finishes) {
            $billed = Money::of((string) Invoice::query()->where('purchase_order_id', $order->id)->whereNotIn('status', [InvoiceStatus::Draft, InvoiceStatus::Rejected])
                ->when($invoice->id, fn (Builder $query, int $id) => $query->whereKeyNot($id))->sum('tax_total'));
            $left = Money::of($order->tax_total)->subtract($billed);

            if (! $left->isNegative()) {
                return $left;
            }
        }

        return $addition->amountFor($base);
    }

    /** @param Collection<int, InvoiceItem> $items */
    private function spreadTax(Collection $items, ?DocumentTax $addition, Money $total): void
    {
        $base = $spread = Money::zero();
        $last = $items->keys()->last();

        foreach ($items as $index => $item) {
            $base = $base->add(Money::of($item->line_total));
            $cumulative = $index === $last || $addition === null ? $total : $addition->amountFor($base);
            $cumulative = $cumulative->compare($total) > 0 ? $total : $cumulative;
            $item->forceFill(['tax_amount' => $cumulative->subtract($spread)->amount]);
            $spread = $cumulative;
        }
    }

    /** @param Collection<int, InvoiceItem> $previous */
    private function rest(string $whole, Collection $previous, string $column): Money
    {
        $rest = $previous->reduce(fn (Money $left, InvoiceItem $item): Money => $left->subtract(Money::of((string) $item->getAttribute($column))), Money::of($whole));

        return $rest->isNegative() ? Money::zero() : $rest;
    }
}
