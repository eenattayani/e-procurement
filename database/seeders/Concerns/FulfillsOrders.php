<?php

namespace Database\Seeders\Concerns;

use App\Domain\Invoicing\Actions\MatchInvoice;
use App\Domain\Invoicing\Actions\RecordInvoicePayment;
use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Actions\RecordDirectQuote;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SendPurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Receiving\Actions\AttachReceiptFile;
use App\Domain\Receiving\Actions\InspectReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Domain\Receiving\Enums\ReceiptFileKind;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Vendor\Models\VendorUser;
use Database\Seeders\DemoPdf;
use Illuminate\Support\Facades\Date;

/** Pembelian langsung, penerimaan, invoice, dan pembayaran. Dipakai bersama BuildsDocuments dan RunsSourcing. */
trait FulfillsOrders
{
    /** Pembelian langsung dari PR sampai PO dikonfirmasi vendor. */
    private function purchase(string $title, string $item, string $quantity, int $vendor, string $price, int $daysAgo, string $term = 'NET30', string $requester = 'requester2'): PurchaseOrder
    {
        $this->daysAgo($daysAgo);
        $requisition = $this->need($title, [[$item, $quantity]], $requester);
        app(RecordDirectQuote::class)->execute($this->users['officer'], $requisition, [
            'vendor_id' => $this->vendor($vendor)->vendor_id, 'amount' => bcmul($price, $quantity, 2), 'quoted_at' => Date::now()->toDateString(), 'file' => DemoPdf::make("Penawaran {$title}"),
        ]);
        $order = app(SavePurchaseOrder::class)->execute($this->users['officer'], [
            ...$this->terms(), 'payment_term_id' => PaymentTerm::query()->where('code', $term)->firstOrFail()->id, 'vendor_id' => $this->vendor($vendor)->vendor_id,
            'delivery_at' => $this->now->copy()->subDays(max(0, $daysAgo - 10))->toDateString(),
            'lines' => $requisition->items()->get()->map(fn (PurchaseRequisitionItem $line): array => ['id' => $line->id, 'quantity' => $line->quantity, 'unit_price' => $price, 'discount' => '0'])->all(),
        ], $requisition);

        return $this->acknowledge($this->approvedOrder($order, $daysAgo - 1), $daysAgo - 2);
    }

    private function acknowledge(PurchaseOrder $order, int $daysAgo): PurchaseOrder
    {
        app(SendPurchaseOrder::class)->execute($this->users['officer'], $order);
        $this->daysAgo($daysAgo);

        return app(AcknowledgePurchaseOrder::class)->execute($this->supplier($order), $order->refresh(), 'Pesanan kami proses (contoh).')->refresh();
    }

    private function draftReceipt(PurchaseOrder $order, ?string $quantity, int $daysAgo, ?int $term = null, string $type = 'goods'): Receipt
    {
        $this->daysAgo($daysAgo);
        $receipt = app(SaveReceipt::class)->execute($this->users['warehouse'], [
            'type' => $type, 'received_at' => Date::now()->toDateString(), 'delivery_note_number' => "SJ-CONTOH-{$order->id}", 'note' => null, 'contract_term_id' => $term,
            'lines' => $order->items()->get()->map(fn (PurchaseOrderItem $item): array => ['id' => $item->id, 'quantity' => $quantity ?? bcsub($item->quantity, $item->received_quantity, 4)])->all(),
        ], $order->refresh());
        app(AttachReceiptFile::class)->execute($this->users['warehouse'], $receipt, DemoPdf::make("Surat jalan {$order->number}"), ReceiptFileKind::DeliveryNote);

        return $receipt->refresh();
    }

    /** @param int $short Jumlah yang ditolak dari setiap item, bila tidak menulis jumlah yang diterima */
    private function inspect(Receipt $receipt, ?string $accepted = null, int $short = 0): Receipt
    {
        return app(InspectReceipt::class)->execute($this->users['warehouse'], $receipt, [
            'items' => $receipt->items()->get()->mapWithKeys(fn (ReceiptItem $item): array => [$item->id => [
                'accepted' => $accepted ?? bcsub($item->quantity_received, (string) $short, 4), 'nonconformity' => $accepted === null && $short === 0 ? null : 'Rusak saat pengiriman (contoh).',
            ]])->all(),
        ]);
    }

    private function receive(PurchaseOrder $order, ?string $quantity, int $daysAgo, ?string $accepted = null, ?int $term = null, string $type = 'goods'): Receipt
    {
        return app(PostReceipt::class)->execute($this->users['warehouse'], $this->inspect($this->draftReceipt($order, $quantity, $daysAgo, $term, $type), $accepted))->refresh();
    }

    private function invoice(PurchaseOrder $order, ?string $quantity, int $daysAgo, ?string $price = null, ?int $term = null): Invoice
    {
        $this->daysAgo($daysAgo);
        $supplier = $this->supplier($order);
        $number = sprintf('INV-CONTOH-%03d', $order->id);
        $invoice = app(SaveInvoice::class)->execute($supplier, [
            'vendor_invoice_number' => $number, 'invoice_date' => Date::now()->toDateString(), 'tax_invoice_number' => sprintf('010.000-00.%08d', $order->id), 'note' => null, 'contract_term_id' => $term,
            'file' => DemoPdf::make("Invoice {$number}"), 'tax_file' => DemoPdf::make("Faktur pajak {$number}"),
            'lines' => $order->items()->get()->map(fn (PurchaseOrderItem $item): array => ['id' => $item->id, 'quantity' => $quantity ?? $item->quantity, 'unit_price' => $price ?? $item->unit_price])->all(),
        ], $order->refresh());

        return app(SubmitInvoice::class)->execute($supplier, $invoice->refresh())->refresh();
    }

    private function approvedInvoice(PurchaseOrder $order, ?string $quantity, int $daysAgo, bool $withholding = false, ?int $term = null): Invoice
    {
        $invoice = $this->invoice($order, $quantity, $daysAgo, term: $term);
        $this->daysAgo($daysAgo - 1);
        app(MatchInvoice::class)->execute($this->users['finance'], $invoice);
        app(SubmitInvoiceApproval::class)->execute($this->users['finance'], $invoice->refresh(), ['withholding_tax_id' => $withholding ? Tax::query()->where('code', 'PPH23')->firstOrFail()->id : null]);
        $this->approve($invoice, ['finance']);

        return $invoice->refresh();
    }

    /** Tanpa nominal berarti melunasi sisanya. */
    private function pay(Invoice $invoice, int $daysAgo, ?string $amount = null): void
    {
        $this->daysAgo($daysAgo);
        app(RecordInvoicePayment::class)->execute($this->users['finance'], $invoice, [
            'amount' => $amount ?? $invoice->outstanding()->amount, 'paid_at' => Date::now()->toDateString(), 'reference' => sprintf('TRF-CONTOH-%03d', $invoice->id), 'file' => DemoPdf::make("Bukti transfer {$invoice->number}"),
        ]);
    }

    private function supplier(PurchaseOrder $order): VendorUser
    {
        return VendorUser::query()->where('vendor_id', $order->vendor_id)->orderBy('id')->firstOrFail();
    }
}
