<?php

namespace App\Domain\Invoicing;

use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Apa saja yang dapat ditagih vendor atas sebuah PO. Dipakai formulir dan SaveInvoice. */
class InvoiceSources
{
    /** @return Collection<int, ContractTerm> Termin yang BAST-nya sudah disahkan dan belum ditagih */
    public function terms(PurchaseOrder $order, ?int $exceptInvoiceId = null): Collection
    {
        return ContractTerm::query()->whereIn('id', $order->receipts()->reorder()->where('status', ReceiptStatus::Posted)->whereNotNull('contract_term_id')->select('contract_term_id'))
            ->whereNotIn('id', Invoice::query()->where('purchase_order_id', $order->id)->where('status', '!=', InvoiceStatus::Rejected)->whereNotNull('contract_term_id')
                ->when($exceptInvoiceId, fn (Builder $query, int $id) => $query->whereKeyNot($id))->select('contract_term_id'))
            ->orderBy('sequence')->get();
    }

    /** Penerimaan per jumlah, di luar termin. */
    public function allowsQuantities(PurchaseOrder $order): bool
    {
        return $order->receipts()->where('status', ReceiptStatus::Posted)->whereNull('contract_term_id')->exists();
    }

    /** @return array<int, string> Jumlah per item PO dari BAST termin */
    public function termQuantities(PurchaseOrder $order, ContractTerm $term): array
    {
        $receipt = $order->receipts()->where('status', ReceiptStatus::Posted)->where('contract_term_id', $term->id)->with('items')->firstOrFail();

        return $receipt->items->mapWithKeys(fn ($item): array => [$item->po_item_id => $item->kept()])->all();
    }

    /** @return array<int, string> Diterima baik dikurangi semua tagihan yang sudah diajukan, menurut item PO */
    public function billable(PurchaseOrder $order, ?int $exceptInvoiceId = null): array
    {
        $queued = InvoiceItem::query()->whereHas('invoice', fn (Builder $query) => $query->where('purchase_order_id', $order->id)->whereIn('status', InvoiceStatus::inProcess())
            ->when($exceptInvoiceId, fn (Builder $other, int $id) => $other->whereKeyNot($id)))->groupBy('po_item_id')->selectRaw('po_item_id, SUM(quantity) as total')->toBase()->pluck('total', 'po_item_id');

        return $order->items()->get()->mapWithKeys(function (PurchaseOrderItem $item) use ($queued): array {
            $left = Quantity::subtract(Quantity::subtract($item->received_quantity, $item->invoiced_quantity), (string) ($queued[$item->id] ?? '0'));

            return [$item->id => Quantity::compare($left, '0') > 0 ? $left : '0'];
        })->all();
    }

    public function canBill(PurchaseOrder $order): bool
    {
        return collect($this->billable($order))->contains(fn (string $quantity): bool => Quantity::compare($quantity, '0') > 0);
    }
}
