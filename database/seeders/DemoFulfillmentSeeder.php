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
use App\Domain\Invoicing\Actions\ReturnInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Ordering\Actions\ClosePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use Database\Seeders\Concerns\BuildsDocuments;
use Database\Seeders\Concerns\FulfillsOrders;
use Database\Seeders\Concerns\RunsSourcing;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder setelah tender ada. Kontrak, penerimaan, invoice, dan pembayaran pada setiap tahap. */
class DemoFulfillmentSeeder extends Seeder
{
    use BuildsDocuments, FulfillsOrders, RunsSourcing;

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
            $this->finish();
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
}
