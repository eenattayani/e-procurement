<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Actions\RecordDirectQuote;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SendPurchaseOrder;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Sourcing\Actions\AnswerQuestion;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\CloseDuePackages;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\RequestClarification;
use App\Domain\Sourcing\Enums\SourcingStatus;
use Database\Seeders\Concerns\BuildsDocuments;
use Database\Seeders\Concerns\RunsQuotations;
use Database\Seeders\Concerns\RunsSourcing;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder setelah PR ada. RFQ dan PO pada setiap tahap yang memiliki layar. */
class DemoSourcingSeeder extends Seeder
{
    use BuildsDocuments, RunsQuotations, RunsSourcing;

    /** @param array<string, User> $users */
    public function run(array $users): void
    {
        $this->begin($users);

        try {
            $this->daysAgo(30);
            $this->budget = $this->budget($this->users['requester2'], 'OPS-SARANA', 'Sarana dan perlengkapan operasional', null, '400000000');

            $this->awardedPerItem();
            $this->revisedOrder();
            $this->directPurchase();
            $this->awaitingAward();
            $this->evaluating();
            $this->waitingToOpen();
            $this->cancelled();
            $this->receivingBids();
            $this->draft();
        } finally {
            $this->finish();
        }
    }

    /** Dua pemenang. PO pertama sudah dikonfirmasi vendor, PO kedua menunggu konfirmasi. */
    private function awardedPerItem(): void
    {
        $package = $this->opened('Printer dan tetikus kantor lapangan', [['TI-003', '5'], ['TI-006', '40']], [1, 2, 8], [['3900000', '130000'], ['3650000', '162000'], ['3800000', '158000']], daysAgo: 24, overrides: ['award_mode' => 'item']);
        $this->score($package, 'committee1', [['82', '78'], ['88', '85'], ['80', '80']]);
        $this->score($package, 'committee2', [['80', '80'], ['86', '84'], ['78', '82']]);
        $awards = $this->award($package, 16);

        foreach ($awards as $index => $award) {
            $this->daysAgo(14);
            $order = $this->approvedOrder($this->order($award), 13);
            app(SendPurchaseOrder::class)->execute($this->users['officer'], $order);

            if ($index === 0) {
                $this->daysAgo(12);
                app(AcknowledgePurchaseOrder::class)->execute($this->vendorUser($award->vendor_id), $order->refresh(), 'Barang siap dikirim sesuai jadwal.');
            }
        }
    }

    /** Satu PO sedang direvisi, satu lagi disetujui dan siap dikirim. Sisanya masih dapat dibuatkan PO. */
    private function revisedOrder(): void
    {
        $package = $this->opened('Sepatu keselamatan regu lapangan', [['APD-002', '80']], [4, 5, 6], [['372000'], ['365000'], ['380000']], daysAgo: 22);
        $this->score($package, 'committee1', [['85', '80'], ['84', '82'], ['75', '78']]);
        $this->score($package, 'committee2', [['86', '82'], ['82', '80'], ['76', '74']]);
        [$award] = $this->award($package, 14);

        $this->daysAgo(11);
        $order = $this->approvedOrder($this->order($award, '50'), 10);
        app(SendPurchaseOrder::class)->execute($this->users['officer'], $order);
        $this->daysAgo(2);
        app(RevisePurchaseOrder::class)->execute($this->users['officer'], $order->refresh(), 'Alamat pengiriman pindah ke gudang baru (contoh).');
        $this->approvedOrder($this->order($award, '20'), 1);
    }

    /** Pembelian langsung dengan tiga penawaran, menunggu Procurement Manager. */
    private function directPurchase(): void
    {
        $this->daysAgo(9);
        $requisition = $this->need('Monitor ruang kendali', [['TI-002', '4']]);

        foreach ([[1, '8200000'], [2, '7960000'], [8, '8350000']] as [$vendor, $amount]) {
            app(RecordDirectQuote::class)->execute($this->users['officer'], $requisition, [
                'vendor_id' => $this->vendor($vendor)->vendor_id, 'amount' => $amount, 'quoted_at' => Date::now()->toDateString(), 'file' => DemoPdf::make("Penawaran monitor - vendor {$vendor}"),
            ]);
        }

        $order = app(SavePurchaseOrder::class)->execute($this->users['officer'], [
            ...$this->terms(), 'vendor_id' => $this->vendor(2)->vendor_id,
            'lines' => $requisition->items()->get()->map(fn (PurchaseRequisitionItem $item): array => ['id' => $item->id, 'quantity' => $item->quantity, 'unit_price' => '1990000', 'discount' => '0'])->all(),
        ], $requisition);
        $this->daysAgo(1);
        app(SubmitPurchaseOrder::class)->execute($this->users['officer'], $order);
    }

    private function awaitingAward(): void
    {
        $package = $this->opened('Switch jaringan gudang', [['TI-004', '6']], [1, 2, 5], [['4150000'], ['4050000'], ['3990000']], daysAgo: 15);
        $this->score($package, 'committee1', [['80', '82'], ['90', '88'], ['74', '76']]);
        $this->score($package, 'committee2', [['82', '80'], ['88', '90'], ['76', '72']]);
        $this->daysAgo(2);
        app(LockEvaluation::class)->execute($this->users['officer'], $package->refresh());
        $this->propose($package);
    }

    /** Satu evaluator sudah menilai, satu lagi belum. */
    private function evaluating(): void
    {
        $package = $this->opened('Helm dan rompi keselamatan', [['APD-001', '120'], ['APD-003', '120']], [4, 5, 6], [['82000', '43000'], ['79000', '44500'], ['84000', '41000']], daysAgo: 10);
        $this->score($package, 'committee1', [['84', '80'], ['80', '78'], ['82', '75']]);
        app(RequestClarification::class)->execute($this->users['officer'], $package, ['participant_id' => $this->participant($package, 5), 'question' => 'Mohon jelaskan masa garansi helm (contoh).']);
    }

    /** Batas waktunya sudah lewat, sehingga petugas dapat langsung mencoba membuka penawaran. */
    private function waitingToOpen(): void
    {
        $package = $this->published('Monitor ruang operasi', [['TI-002', '10']], [1, 2, 8], daysAgo: 8, days: 7);

        foreach ([1 => '2080000', 2 => '2010000', 8 => '2150000'] as $vendor => $price) {
            $this->bid($package, $vendor, [$price]);
        }

        Date::setTestNow($this->now);
        app(CloseDuePackages::class)->execute();
    }

    private function cancelled(): void
    {
        $package = $this->published('Buku agenda tahunan', [['ATK-005', '300']], [1, 3, 6], daysAgo: 7, days: 10);
        $this->daysAgo(5);
        app(FailPackage::class)->execute($this->users['officer'], $package, SourcingStatus::Cancelled, 'Rancangan sampul belum disetujui (contoh).');
    }

    /** Masih menerima penawaran. Vendor 03 belum menawar, sehingga dapat dicoba dari portalnya. */
    private function receivingBids(): void
    {
        $package = $this->published('Kertas dan tinta semester pertama', [['ATK-001', '200'], ['ATK-004', '60']], [1, 3, 6], daysAgo: 2, days: 9);
        $answered = app(AskQuestion::class)->execute($this->vendor(1), $package, 'Apakah pengiriman boleh dibagi dua tahap?');
        app(AnswerQuestion::class)->execute($this->users['officer'], $answered, ['published_question' => 'Apakah pengiriman boleh dibagi dua tahap?', 'answer' => 'Boleh, paling lambat 30 hari sejak PO.']);
        $this->daysAgo(1);
        app(AskQuestion::class)->execute($this->vendor(3), $package, 'Apakah tinta harus asli pabrikan printer?');
        $this->bid($package, 1, ['54000', '93000']);
        $this->bid($package, 6, ['53500', '96000']);
    }

    private function draft(): void
    {
        $requisition = PurchaseRequisition::query()->where('title', 'Perlengkapan keselamatan lapangan')->firstOrFail();
        $this->package($requisition, 'Perlengkapan keselamatan lapangan', [4, 5, 6], 14);
    }
}
