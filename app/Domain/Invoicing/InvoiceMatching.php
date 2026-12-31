<?php

namespace App\Domain\Invoicing;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Invoicing\Models\InvoiceMatchResult;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;

/** Three-way matching: invoice dibandingkan dengan penerimaan dan harga PO (PRD 4.7). PO sudah dikunci pemanggil. */
class InvoiceMatching
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Mencocokkan ulang setiap baris dan menyimpan hasilnya.
     *
     * @return bool Semua baris cocok atau masih dalam toleransi
     */
    public function run(Invoice $invoice, PurchaseOrder $order): bool
    {
        $results = $this->compare($invoice, $order);
        InvoiceMatchResult::query()->whereIn('invoice_item_id', $invoice->items()->select('id'))->delete();

        foreach ($results as $result) {
            $result->save();
        }

        return collect($results)->every(fn (InvoiceMatchResult $result): bool => $result->is_matched);
    }

    /** Selisih yang disetujui penyetuju tidak boleh bertambah sampai invoice disahkan, misalnya karena ada retur. */
    public function hasWorsened(Invoice $invoice, PurchaseOrder $order): bool
    {
        $known = InvoiceMatchResult::query()->whereIn('invoice_item_id', $invoice->items()->select('id'))->get()->keyBy('invoice_item_id');

        return collect($this->compare($invoice, $order))->contains(function (InvoiceMatchResult $result) use ($known): bool {
            $before = $known->get($result->invoice_item_id);

            return ! $result->is_matched && ($before === null || $before->is_matched || Quantity::compare($result->quantity_variance, $before->quantity_variance) > 0);
        });
    }

    /** @return list<InvoiceMatchResult> Belum disimpan */
    private function compare(Invoice $invoice, PurchaseOrder $order): array
    {
        $lines = $order->items()->get()->keyBy('id');
        $queued = $this->queuedBefore($invoice);
        $results = [];

        foreach ($invoice->items()->get() as $item) {
            /** @var PurchaseOrderItem $line */
            $line = $lines[$item->po_item_id];
            $billable = Quantity::subtract(Quantity::subtract($line->received_quantity, $line->invoiced_quantity), $queued[$line->id] ?? '0');
            $billable = Quantity::compare($billable, '0') < 0 ? '0' : $billable;
            $excess = Quantity::subtract($item->quantity, $billable);
            $excess = Quantity::compare($excess, '0') < 0 ? '0' : $excess;
            $price = Money::of($item->unit_price)->subtract(Money::of($line->unit_price));
            $distance = $price->isNegative() ? Money::zero()->subtract($price) : $price;
            $isMatched = Quantity::compare($excess, Quantity::percentage($billable, $this->settings->string('invoice.quantity_tolerance'))) <= 0
                && $distance->compare(Money::of($line->unit_price)->portion($this->settings->string('invoice.price_tolerance'), '100')) <= 0;

            $results[] = (new InvoiceMatchResult)->forceFill([
                'invoice_item_id' => $item->id, 'quantity_billable' => $billable, 'quantity_variance' => $excess, 'price_variance' => $price->amount, 'is_matched' => $isMatched, 'checked_at' => now(),
            ]);
        }

        return $results;
    }

    /** @return array<int, string> Jumlah pada invoice lain yang lebih dulu diajukan, menurut item PO */
    private function queuedBefore(Invoice $invoice): array
    {
        return InvoiceItem::query()->whereHas('invoice', fn (Builder $other) => $other->where('purchase_order_id', $invoice->purchase_order_id)->whereKeyNot($invoice->id)->whereIn('status', InvoiceStatus::inProcess())
            ->where(fn (Builder $earlier) => $earlier->where('submitted_at', '<', $invoice->submitted_at)->orWhere(fn (Builder $same) => $same->where('submitted_at', $invoice->submitted_at)->where('id', '<', $invoice->id))))
            ->groupBy('po_item_id')->selectRaw('po_item_id, SUM(quantity) as total')->toBase()->pluck('total', 'po_item_id')->map(strval(...))->all();
    }
}
