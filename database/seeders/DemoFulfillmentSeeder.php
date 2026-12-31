<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Actions\AttachContractFile;
use App\Domain\Contract\Actions\CompleteObligation;
use App\Domain\Contract\Actions\RecordContractGuarantee;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\Actions\SubmitContract;
use App\Domain\Contract\Actions\SubmitContractAmendment;
use App\Domain\Contract\Models\Contract;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Invoicing\Actions\MatchInvoice;
use App\Domain\Invoicing\Actions\RecordInvoicePayment;
use App\Domain\Invoicing\Actions\ReturnInvoice;
use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Actions\ClosePurchaseOrder;
use App\Domain\Ordering\Actions\RecordDirectQuote;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SendPurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Receiving\Actions\AttachReceiptFile;
use App\Domain\Receiving\Actions\InspectReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Domain\Receiving\Enums\ReceiptFileKind;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Vendor\Models\VendorUser;
use Database\Seeders\Concerns\BuildsDocuments;
use Database\Seeders\Concerns\RunsSourcing;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder setelah tender ada. Kontrak, penerimaan, invoice, dan pembayaran pada setiap tahap. */
class DemoFulfillmentSeeder extends Seeder
{
    use BuildsDocuments, RunsSourcing;

    /** @param array<string, User> $users */
    public function run(array $users): void
    {
        $this->begin($users);

        try {
            $this->daysAgo(75);
            $this->budget = $this->budget($this->users['requester2'], 'OPS-RUTIN', 'Belanja rutin operasional', null, '200000000');

            $this->settledService();
            $this->overdue();
            $this->partiallyPaid();
            $this->endingContract();
            $this->mismatched();
            $this->awaitingApproval();
            $this->closedEarly();
            $this->awaitingVerification();
            $this->returnedToVendor();
            $this->billable();
            $this->receiving();
            $this->pendingContract();
        } finally {
            Date::setTestNow();
        }
    }

    /** Jasa dengan PPh 23, sudah lunas dan PO-nya tertutup sendiri. */
    private function settledService(): void
    {
        $order = $this->purchase('Pembersihan kaca gedung semester kedua', 'JBERSIH-002', '1', 6, '7400000', 70, 'NET14');
        $this->receive($order, '1', 60, type: 'service');
        $invoice = $this->approvedInvoice($order, '1', 58, withholding: true);
        $this->pay($invoice, 45);
    }

    /** Disetujui tetapi belum dibayar sampai lewat jatuh tempo. */
    private function overdue(): void
    {
        $order = $this->purchase('Rompi reflektif cadangan', 'APD-003', '100', 5, '44000', 60, 'NET14');
        $this->receive($order, '100', 40);
        $this->approvedInvoice($order, '100', 38);
    }

    private function partiallyPaid(): void
    {
        $order = $this->purchase('Kursi kerja ruang rapat', 'FURN-002', '5', 3, '1600000', 40);
        $this->receive($order, '5', 30);
        $invoice = $this->approvedInvoice($order, '5', 28);
        $this->pay($invoice, 5, '4000000');
    }

    /** Kontrak hasil tender yang berakhir 20 hari lagi. Termin pertama lunas, termin kedua belum diterima, dan satu addendum menunggu Legal. */
    private function endingContract(): void
    {
        $award = Award::query()->with('items')->whereHas('package', fn ($query) => $query->where('title', 'Laptop kantor wilayah barat'))->firstOrFail();
        $this->daysAgo(22);
        $contract = $this->contract(['award_id' => $award->id, 'title' => 'Pengadaan laptop kantor wilayah barat', 'value' => '277722000', 'terms' => [['name' => 'Pengiriman tahap 1', 'percentage' => '50'], ['name' => 'Pengiriman tahap 2', 'percentage' => '50']]], 20);
        $this->approve($contract, ['legal2', 'management']);
        app(RecordContractGuarantee::class)->execute($this->users['legal1'], $contract->refresh(), [
            'issuer' => 'Bank Contoh (fiktif)', 'number' => 'JP-CONTOH-002', 'amount' => '13886100', 'valid_until' => $this->now->copy()->addDays(50)->toDateString(), 'file' => DemoPdf::make('Jaminan pelaksanaan JP-CONTOH-002'),
        ]);

        $this->daysAgo(20);
        $order = app(SavePurchaseOrder::class)->execute($this->users['officer'], [
            ...$this->terms(), 'payment_term_id' => PaymentTerm::query()->where('code', 'NET14')->firstOrFail()->id, 'contract_id' => $contract->id,
            'lines' => $award->items->map(fn (AwardItem $item): array => ['id' => $item->id, 'quantity' => $item->quantity])->all(),
        ], $award);
        $this->acknowledge($this->approvedOrder($order, 19), 18);

        $terms = $contract->terms()->get()->values();
        $this->receive($order, '0', 12, term: $terms[0]->id);
        $invoice = $this->approvedInvoice($order, '0', 10, term: $terms[0]->id);
        $this->pay($invoice, 3);
        app(CompleteObligation::class)->execute($this->users['legal1'], $contract->obligations()->firstOrFail(), 'Pelatihan selesai (contoh).');

        $this->daysAgo(1);
        app(SubmitContractAmendment::class)->execute($this->users['legal1'], $contract->refresh(), [
            'reason' => 'Lokasi cabang kedua belum siap menerima barang (contoh).', 'new_ends_at' => $this->now->copy()->addDays(80)->toDateString(), 'file' => DemoPdf::make('Addendum perpanjangan waktu'),
        ]);
    }

    /** Vendor menagih seluruh pesanan padahal dua unit ditolak gudang. Menunggu Finance, lalu Procurement Manager. */
    private function mismatched(): void
    {
        $order = $this->purchase('Rak dokumen gudang', 'FURN-005', '10', 3, '860000', 25);
        $this->receive($order, '10', 14, accepted: '8');
        $invoice = $this->invoice($order, '10', 8);
        $this->daysAgo(6);
        app(MatchInvoice::class)->execute($this->users['finance'], $invoice);
        app(SubmitInvoiceApproval::class)->execute($this->users['finance'], $invoice->refresh(), ['reason' => 'Vendor mengirim dua unit pengganti minggu ini (contoh).']);
    }

    /** Cocok dan menunggu Finance. */
    private function awaitingApproval(): void
    {
        $order = $this->purchase('Lampu LED koridor', 'LIST-001', '120', 5, '41000', 22);
        $this->receive($order, '120', 11);
        $invoice = $this->invoice($order, '120', 7);
        $this->daysAgo(4);
        app(MatchInvoice::class)->execute($this->users['finance'], $invoice);
        app(SubmitInvoiceApproval::class)->execute($this->users['finance'], $invoice->refresh(), []);
    }

    /** Sisa pesanan tidak dikirim lagi, sehingga PO ditutup dan komitmennya dilepas. */
    private function closedEarly(): void
    {
        $order = $this->purchase('Panel listrik ruang server', 'LIST-005', '4', 5, '1400000', 38);
        $this->receive($order, '3', 26);
        $this->pay($this->approvedInvoice($order, '3', 24), 16);
        app(ClosePurchaseOrder::class)->execute($this->users['officer'], $order->refresh(), 'Tipe panel sudah tidak diproduksi (contoh).');
    }

    /** Harga pada invoice lebih tinggi dari PO. finance dapat mencoba pencocokan dari sini. */
    private function awaitingVerification(): void
    {
        $order = $this->purchase('Monitor ruang pelatihan', 'TI-002', '4', 2, '1980000', 16);
        $this->receive($order, '4', 6);
        $this->invoice($order, '4', 2, price: '2050000');
    }

    private function returnedToVendor(): void
    {
        $order = $this->purchase('Tisu gulung semua lantai', 'BERSIH-003', '60', 6, '46500', 18);
        $this->receive($order, '60', 9);
        $invoice = $this->invoice($order, '60', 5);
        $this->daysAgo(3);
        app(ReturnInvoice::class)->execute($this->users['finance'], $invoice, 'Nomor faktur pajak pada berkas berbeda dengan isian (contoh).');
    }

    /** Diterima sebagian dengan retur dan belum ditagih. vendor01 dapat mencoba membuat invoice. */
    private function billable(): void
    {
        $order = $this->purchase('Spidol dan perlengkapan rapat', 'ATK-006', '50', 1, '96000', 15);
        $receipt = $this->receive($order, '40', 6);
        $this->daysAgo(2);
        app(ReturnReceivedItem::class)->execute($this->users['warehouse'], $receipt->items()->firstOrFail(), ['quantity' => '5', 'reason' => 'Tinta kering (contoh).', 'returned_at' => Date::now()->toDateString()]);
    }

    /** Satu penerimaan masih draft dan satu lagi sudah diperiksa. warehouse dapat melanjutkan keduanya. */
    private function receiving(): void
    {
        $order = $this->purchase('Kabel jaringan lantai 2', 'TI-005', '500', 5, '6300', 12);
        $this->draftReceipt($order, '200', 1);
        $order = $this->purchase('Baterai UPS ruang server', 'LIST-006', '20', 5, '280000', 13);
        $this->inspect($this->draftReceipt($order, '20', 1), '19');
    }

    /** Kontrak payung yang menunggu Management. */
    private function pendingContract(): void
    {
        $this->daysAgo(4);
        $contract = $this->contract([
            'vendor_id' => $this->vendor(6)->vendor_id, 'title' => 'Jasa kebersihan gedung satu tahun', 'value' => '222000000',
            'terms' => array_map(fn (int $quarter): array => ['name' => "Triwulan {$quarter}", 'percentage' => '25'], [1, 2, 3, 4]),
        ], 365);
        $this->daysAgo(2);
        $this->decide('legal2', $contract);
    }

    /** @param array<string, mixed> $data */
    private function contract(array $data, int $endsIn): Contract
    {
        $contract = app(SaveContract::class)->execute($this->users['legal1'], [
            'starts_at' => Date::now()->toDateString(), 'ends_at' => $this->now->copy()->addDays($endsIn)->toDateString(), 'description' => 'Ruang lingkup mengikuti dokumen terlampir (contoh).',
            'obligations' => [['description' => 'Pelatihan pengguna', 'due_at' => $this->now->copy()->addDays(5)->toDateString()], ['description' => 'Laporan bulanan', 'due_at' => $this->now->copy()->addDays(15)->toDateString()]], ...$data,
        ]);
        app(AttachContractFile::class)->execute($this->users['legal1'], $contract, DemoPdf::make("Kontrak {$contract->number}"));

        return app(SubmitContract::class)->execute($this->users['legal1'], $contract->refresh());
    }

    /** Pembelian langsung dari PR sampai PO dikonfirmasi vendor. */
    private function purchase(string $title, string $item, string $quantity, int $vendor, string $price, int $daysAgo, string $term = 'NET30'): PurchaseOrder
    {
        $this->daysAgo($daysAgo);
        $requisition = $this->need($title, [[$item, $quantity]]);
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

    private function draftReceipt(PurchaseOrder $order, string $quantity, int $daysAgo, ?int $term = null, string $type = 'goods'): Receipt
    {
        $this->daysAgo($daysAgo);
        $receipt = app(SaveReceipt::class)->execute($this->users['warehouse'], [
            'type' => $type, 'received_at' => Date::now()->toDateString(), 'delivery_note_number' => "SJ-CONTOH-{$order->id}", 'note' => null, 'contract_term_id' => $term,
            'lines' => $order->items()->get()->map(fn (PurchaseOrderItem $item): array => ['id' => $item->id, 'quantity' => $quantity])->all(),
        ], $order->refresh());
        app(AttachReceiptFile::class)->execute($this->users['warehouse'], $receipt, DemoPdf::make("Surat jalan {$order->number}"), ReceiptFileKind::DeliveryNote);

        return $receipt->refresh();
    }

    private function inspect(Receipt $receipt, ?string $accepted = null): Receipt
    {
        return app(InspectReceipt::class)->execute($this->users['warehouse'], $receipt, [
            'items' => $receipt->items()->get()->mapWithKeys(fn (ReceiptItem $item): array => [$item->id => ['accepted' => $accepted ?? $item->quantity_received, 'nonconformity' => $accepted === null ? null : 'Rusak saat pengiriman (contoh).']])->all(),
        ]);
    }

    private function receive(PurchaseOrder $order, string $quantity, int $daysAgo, ?string $accepted = null, ?int $term = null, string $type = 'goods'): Receipt
    {
        return app(PostReceipt::class)->execute($this->users['warehouse'], $this->inspect($this->draftReceipt($order, $quantity, $daysAgo, $term, $type), $accepted))->refresh();
    }

    private function invoice(PurchaseOrder $order, string $quantity, int $daysAgo, ?string $price = null, ?int $term = null): Invoice
    {
        $this->daysAgo($daysAgo);
        $supplier = $this->supplier($order);
        $number = sprintf('INV-CONTOH-%03d', $order->id);
        $invoice = app(SaveInvoice::class)->execute($supplier, [
            'vendor_invoice_number' => $number, 'invoice_date' => Date::now()->toDateString(), 'tax_invoice_number' => sprintf('010.000-00.%08d', $order->id), 'note' => null, 'contract_term_id' => $term,
            'file' => DemoPdf::make("Invoice {$number}"), 'tax_file' => DemoPdf::make("Faktur pajak {$number}"),
            'lines' => $order->items()->get()->map(fn (PurchaseOrderItem $item): array => ['id' => $item->id, 'quantity' => $quantity, 'unit_price' => $price ?? $item->unit_price])->all(),
        ], $order->refresh());

        return app(SubmitInvoice::class)->execute($supplier, $invoice->refresh())->refresh();
    }

    private function approvedInvoice(PurchaseOrder $order, string $quantity, int $daysAgo, bool $withholding = false, ?int $term = null): Invoice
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
