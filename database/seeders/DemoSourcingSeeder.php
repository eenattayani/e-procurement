<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Evaluation\Actions\ProposeAward;
use App\Domain\Evaluation\Actions\SaveScores;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Actions\RecordDirectQuote;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SendPurchaseOrder;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Sourcing\Actions\AnswerQuestion;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\CloseDuePackages;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\OpenBids;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\RequestClarification;
use App\Domain\Sourcing\Actions\SavePackage;
use App\Domain\Sourcing\Actions\SubmitBid;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\VendorUser;
use Database\Seeders\Concerns\BuildsDocuments;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder setelah PR ada. RFQ dan PO pada setiap tahap yang memiliki layar. */
class DemoSourcingSeeder extends Seeder
{
    use BuildsDocuments;

    private Budget $budget;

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
            Date::setTestNow();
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

    /** @param list<array{string, string}> $items Kode barang dan jumlah */
    private function need(string $title, array $items): PurchaseRequisition
    {
        $requisition = $this->requisition($this->users['requester2'], $title, array_map(fn (array $item): array => [...$item, $this->budget], $items), ['unplanned_reason' => 'Kebutuhan operasional tambahan (contoh).']);
        $this->submit($requisition);
        $this->approve($requisition, ['head2', 'manager', 'management']);

        return $requisition->refresh();
    }

    /**
     * @param  list<int>  $vendors  Nomor akun vendorNN
     * @param  array<string, mixed>  $overrides
     */
    private function package(PurchaseRequisition $requisition, string $title, array $vendors, int $days, array $overrides = []): SourcingPackage
    {
        return app(SavePackage::class)->execute($this->users['officer'], [
            'title' => $title, 'description' => 'Barang baru, bergaransi, dan dikirim ke gudang operasional (contoh).', 'submission_deadline' => Date::now()->addDays($days)->toIso8601String(),
            'evaluation_method' => 'weighted', 'technical_weight' => '60', 'technical_minimum' => '70', 'award_mode' => 'package',
            'pr_item_ids' => $requisition->items()->pluck('id')->all(), 'vendor_ids' => array_map(fn (int $number): int => $this->vendor($number)->vendor_id, $vendors),
            'evaluator_ids' => [$this->users['committee1']->id, $this->users['committee2']->id], 'administrative_criteria' => [['name' => 'Surat penawaran ditandatangani']],
            'technical_criteria' => [['name' => 'Kesesuaian spesifikasi', 'weight' => '60'], ['name' => 'Garansi dan layanan', 'weight' => '40']], ...$overrides,
        ]);
    }

    /**
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  array<string, mixed>  $overrides
     */
    private function published(string $title, array $items, array $vendors, int $daysAgo, int $days, array $overrides = []): SourcingPackage
    {
        $this->daysAgo($daysAgo + 2);
        $requisition = $this->need($title, $items);
        $this->daysAgo($daysAgo);

        return app(PublishPackage::class)->execute($this->users['officer'], $this->package($requisition, $title, $vendors, $days, $overrides));
    }

    /**
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  list<list<string>>  $prices  Harga satuan per vendor
     * @param  array<string, mixed>  $overrides
     */
    private function opened(string $title, array $items, array $vendors, array $prices, int $daysAgo, array $overrides = []): SourcingPackage
    {
        $package = $this->published($title, $items, $vendors, $daysAgo, 4, $overrides);

        foreach ($vendors as $index => $vendor) {
            $this->bid($package, $vendor, $prices[$index]);
        }

        Date::setTestNow($this->now->copy()->subDays($daysAgo - 4)->addHour());

        return app(OpenBids::class)->execute($this->users['officer'], $package->refresh());
    }

    /** @param list<string> $prices */
    private function bid(SourcingPackage $package, int $vendor, array $prices): void
    {
        app(SubmitBid::class)->execute($this->vendor($vendor), $package, [
            'items' => $package->items()->get()->values()->map(fn (SourcingItem $item, int $index): array => ['id' => $item->id, 'unit_price' => $prices[$index], 'discount' => '0', 'note' => null])->all(),
            'delivery_days' => 10 + $vendor, 'valid_until' => $this->now->copy()->addDays(60)->toDateString(), 'note' => 'Garansi resmi satu tahun (contoh).', 'files' => [DemoPdf::make("Surat penawaran {$package->number} - vendor {$vendor}")],
        ]);
    }

    /** @param list<list<string>> $scores Nilai teknis per peserta menurut urutan undangan */
    private function score(SourcingPackage $package, string $evaluator, array $scores): void
    {
        $user = $this->users[$evaluator];
        app(DeclareConflict::class)->execute($user, $package, ['has_conflict' => false, 'note' => null]);

        foreach ($package->participants()->orderBy('id')->pluck('id') as $index => $participant) {
            $technical = 0;
            $rows = $package->criteria()->get()->toBase()->mapWithKeys(function (EvaluationCriterion $criterion) use ($scores, $index, &$technical): array {
                return [$criterion->id => $criterion->stage === CriterionStage::Administrative ? ['passed' => true] : ['score' => $scores[$index][$technical++]]];
            })->all();
            app(SaveScores::class)->execute($user, $package, $participant, $rows);
        }
    }

    private function propose(SourcingPackage $package): void
    {
        $winners = $package->results()->where('rank', 1)->get()->toBase()->mapWithKeys(fn (EvaluationResult $result): array => [$result->sourcing_item_id ?? 0 => $result->participant_id])->all();
        app(ProposeAward::class)->execute($this->users['officer'], $package->refresh(), ['winners' => $winners]);
    }

    /** @return list<Award> */
    private function award(SourcingPackage $package, int $daysAgo): array
    {
        $this->daysAgo($daysAgo);
        app(LockEvaluation::class)->execute($this->users['officer'], $package->refresh());
        $this->propose($package);
        $this->approve($package->refresh(), ['manager', 'management']);

        return array_values($package->awards()->with('items')->orderBy('id')->get()->all());
    }

    private function order(Award $award, ?string $quantity = null): PurchaseOrder
    {
        return app(SavePurchaseOrder::class)->execute($this->users['officer'], [
            ...$this->terms(), 'lines' => $award->items->map(fn (AwardItem $item): array => ['id' => $item->id, 'quantity' => $quantity ?? $item->quantity])->all(),
        ], $award);
    }

    private function approvedOrder(PurchaseOrder $order, int $daysAgo): PurchaseOrder
    {
        app(SubmitPurchaseOrder::class)->execute($this->users['officer'], $order);
        $this->daysAgo($daysAgo);
        $this->approve($order->refresh(), ['manager', 'management', 'finance']);

        return $order->refresh();
    }

    /** @return array<string, mixed> */
    private function terms(): array
    {
        return [
            'payment_term_id' => PaymentTerm::query()->where('code', 'NET30')->firstOrFail()->id, 'delivery_at' => $this->now->copy()->addDays(21)->toDateString(),
            'delivery_address' => 'Gudang Operasional, Jalan Contoh No. 5, Jakarta (fiktif)', 'note' => null, 'withholding_tax_id' => null,
            'tax_id' => Tax::query()->where('code', 'PPN')->validOn(Date::now()->toDateString())->firstOrFail()->id,
        ];
    }

    private function participant(SourcingPackage $package, int $vendor): int
    {
        return $package->participants()->where('vendor_id', $this->vendor($vendor)->vendor_id)->firstOrFail()->id;
    }

    private function vendor(int $number): VendorUser
    {
        return VendorUser::query()->with('vendor')->where('email', sprintf('vendor%02d@demo.test', $number))->firstOrFail();
    }

    private function vendorUser(int $vendorId): VendorUser
    {
        return VendorUser::query()->where('vendor_id', $vendorId)->orderBy('id')->firstOrFail();
    }
}
