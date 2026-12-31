<?php

namespace Tests;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Evaluation\Actions\ProposeAward;
use App\Domain\Evaluation\Actions\SaveScores;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Ordering\Actions\RecordDirectQuote;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SendPurchaseOrder;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Actions\OpenBids;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\SavePackage;
use App\Domain\Sourcing\Actions\SubmitBid;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Tendering\Actions\AnnounceWinner;
use App\Domain\Tendering\Actions\CompleteTender;
use App\Domain\Tendering\Actions\ConfirmOpening;
use App\Domain\Tendering\Actions\LockTechnicalEvaluation;
use App\Domain\Tendering\Actions\RegisterParticipant;
use App\Domain\Tendering\Actions\SaveTender;
use App\Domain\Tendering\Actions\StartEvaluation;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use Workplace;

/** Divisi, anggaran, dan tiga vendor layak, beserta langkah RFQ sampai PO lewat Action yang sebenarnya. */
final class Market
{
    public Workplace $office;

    public Budget $budget;

    public Category $category;

    public User $evaluator;

    /** Anggota panitia kedua, hanya untuk tender. */
    public User $second;

    /** @var list<VendorUser> */
    public array $vendors;

    public function __construct(int $vendors = 3)
    {
        $this->office = new Workplace;
        $this->budget = $this->office->budget('1000000000');
        $this->category = Category::factory()->create();
        $this->evaluator = internalUser(RoleName::TenderCommittee);
        $this->second = internalUser(RoleName::TenderCommittee);
        $this->vendors = array_map(fn (): VendorUser => $this->vendor(), range(1, $vendors));
    }

    /** Vendor yang memenuhi VendorEligibility. Alur verifikasinya diuji di modul Vendor. */
    public function vendor(?Category $category = null): VendorUser
    {
        $account = VendorUser::factory()->create(['vendor_id' => Vendor::factory()->create(['name' => 'PT Uji '.fake()->unique()->numerify('######')])->id]);
        $account->vendor->categories()->attach($category ?? $this->category);

        foreach (VendorDocumentType::query()->mandatory()->get() as $type) {
            $document = (new VendorDocument)->forceFill([
                'vendor_id' => $account->vendor_id, 'type_id' => $type->id, 'number' => 'DOK', 'expires_at' => now()->addYear()->toDateString(), 'status' => ReviewStatus::Verified,
            ]);
            $document->submittedBy()->associate($account);
            $document->save();
        }

        return $account->refresh();
    }

    /** @param list<array{string, string, string}>|null $items Uraian, jumlah, harga satuan */
    public function requisition(?array $items = null, ?Budget $budget = null, ?Workplace $office = null): PurchaseRequisition
    {
        $office ??= $this->office;
        $budget ??= $this->budget;

        return $office->approvedLines($budget, array_map(fn (array $row): array => $office->line($budget, $row[2], [
            'description' => $row[0], 'quantity' => $row[1], 'category_id' => $this->category->id,
        ]), $items ?? [['Laptop', '10', '5000000'], ['Printer', '4', '2000000']]));
    }

    /** @param array<string, mixed> $overrides */
    public function draft(array $overrides = [], ?PurchaseRequisition $requisition = null): SourcingPackage
    {
        return app(SavePackage::class)->execute($this->office->officer, $this->packageData($overrides, isset($overrides['pr_item_ids']) ? null : $requisition ?? $this->requisition()));
    }

    /** @param array<string, mixed> $overrides */
    public function packageData(array $overrides = [], ?PurchaseRequisition $requisition = null): array
    {
        return [
            'title' => 'Perangkat kantor', 'description' => 'Pengadaan perangkat', 'submission_deadline' => now()->addDays(7)->toIso8601String(),
            'evaluation_method' => 'weighted', 'technical_weight' => '60', 'technical_minimum' => '70', 'award_mode' => 'package',
            'pr_item_ids' => $requisition?->items()->pluck('id')->all(), 'vendor_ids' => array_map(fn (VendorUser $account): int => $account->vendor_id, $this->vendors),
            'evaluator_ids' => [$this->evaluator->id], 'administrative_criteria' => [['name' => 'Surat penawaran']],
            'technical_criteria' => [['name' => 'Spesifikasi', 'weight' => '60'], ['name' => 'Layanan', 'weight' => '40']],
            ...$overrides,
        ];
    }

    /** @param array<string, mixed> $overrides */
    public function published(array $overrides = [], ?PurchaseRequisition $requisition = null): SourcingPackage
    {
        return app(PublishPackage::class)->execute($this->office->officer, $this->draft($overrides, $requisition));
    }

    /** @param list<string|null> $prices Harga satuan berurutan menurut item paket */
    public function bid(SourcingPackage $package, int $vendor, array $prices, array $overrides = []): Bid
    {
        return app(SubmitBid::class)->execute($this->vendors[$vendor], $package, $this->bidData($package, $prices, $overrides));
    }

    /** @param list<string|null> $prices */
    public function bidData(SourcingPackage $package, array $prices, array $overrides = []): array
    {
        return [
            'items' => $package->items()->get()->values()->map(fn (SourcingItem $item, int $index): array => ['id' => $item->id, 'unit_price' => $prices[$index] ?? null, 'discount' => '0', 'note' => null])->all(),
            'delivery_days' => 14, 'valid_until' => now()->addDays(60)->toDateString(), 'note' => null, 'files' => [], ...$overrides,
        ];
    }

    /** @param list<list<string|null>> $bids Harga per vendor. Urutannya mengikuti $vendors. */
    public function opened(array $bids = [['5000000', '2000000'], ['4500000', '1900000'], ['4800000', '2100000']], array $overrides = [], ?PurchaseRequisition $requisition = null): SourcingPackage
    {
        $package = $this->published($overrides, $requisition);

        foreach ($bids as $vendor => $prices) {
            $this->bid($package, $vendor, $prices);
        }

        return $this->open($package);
    }

    public function open(SourcingPackage $package): SourcingPackage
    {
        test()->travelTo($package->currentRound()->firstOrFail()->deadline->addMinute());

        return app(OpenBids::class)->execute($this->office->officer, $package->refresh());
    }

    public function participant(SourcingPackage $package, int $vendor): SourcingParticipant
    {
        return $package->participants()->where('vendor_id', $this->vendors[$vendor]->vendor_id)->sole();
    }

    /** @param array<int, array{passed?: bool, scores: list<string>}|list<string>> $results Berindeks urutan vendor */
    public function score(SourcingPackage $package, array $results, ?User $evaluator = null): void
    {
        $evaluator ??= $this->evaluator;

        if ($package->members()->where('user_id', $evaluator->id)->value('has_conflict') === null) {
            app(DeclareConflict::class)->execute($evaluator, $package, ['has_conflict' => false, 'note' => null]);
        }

        $criteria = $package->criteria()->get();

        foreach ($results as $vendor => $result) {
            $passed = $result['passed'] ?? true;
            $technical = $result['scores'] ?? $result;
            $rows = $criteria->where('stage', CriterionStage::Technical)->values()->mapWithKeys(fn (EvaluationCriterion $criterion, int $index): array => [$criterion->id => ['score' => $technical[$index]]])
                ->union($criteria->where('stage', CriterionStage::Administrative)->mapWithKeys(fn (EvaluationCriterion $criterion): array => [$criterion->id => ['passed' => $passed, 'note' => $passed ? null : 'Tidak lengkap']]))->all();
            app(SaveScores::class)->execute($evaluator, $package, $this->participant($package, $vendor)->id, $rows);
        }
    }

    /** Vendor kedua menang dengan harga terendah dan nilai teknis yang sama. */
    public function evaluated(array $overrides = [], ?PurchaseRequisition $requisition = null): SourcingPackage
    {
        $package = $this->opened(overrides: $overrides, requisition: $requisition);
        $this->score($package, [['80', '80'], ['80', '80'], ['80', '80']]);

        return app(LockEvaluation::class)->execute($this->office->officer, $package);
    }

    /** @param array<int, int>|int $winners Urutan vendor per lingkup */
    public function propose(SourcingPackage $package, array|int $winners = 1, ?string $reason = null): SourcingPackage
    {
        $winners = is_int($winners) ? [0 => $winners] : $winners;

        return app(ProposeAward::class)->execute($this->office->officer, $package, [
            'winners' => array_map(fn (int $vendor): int => $this->participant($package, $vendor)->id, $winners), 'reason' => $reason,
        ]);
    }

    public function awarded(array $overrides = [], ?PurchaseRequisition $requisition = null): Award
    {
        $package = $this->propose($this->evaluated($overrides, $requisition));
        $this->approve($package);

        return $package->awards()->with('items')->sole();
    }

    /** Melewati semua tingkat dengan penyetuju yang sebenarnya. */
    public function approve(SourcingPackage|PurchaseOrder $document): void
    {
        $pending = $document instanceof PurchaseOrder ? OrderStatus::PendingApproval : SourcingStatus::AwardApproval;

        foreach ([$this->office->manager, $this->office->management, $this->office->finance] as $approver) {
            if ($document->refresh()->status === $pending && $approver->can('decide', $document->approvalRequests()->latest('id')->firstOrFail())) {
                decide($approver, $document);
            }
        }
    }

    /** @param array<int, string>|null $quantities Berurutan menurut item pemenang */
    public function orderData(Award $award, ?array $quantities = null, array $overrides = []): array
    {
        return [
            'payment_term_id' => PaymentTerm::query()->firstOrCreate(['code' => 'NET30'], ['name' => '30 hari', 'due_days' => 30])->id,
            'delivery_at' => now()->addDays(20)->toDateString(), 'delivery_address' => 'Gudang utama', 'note' => null, 'tax_id' => null, 'withholding_tax_id' => null,
            'lines' => $award->items()->get()->values()->map(fn ($item, int $index): array => ['id' => $item->id, 'quantity' => $quantities[$index] ?? ($quantities === null ? $item->quantity : '0')])->all(),
            ...$overrides,
        ];
    }

    /** @param array<int, string>|null $quantities */
    public function order(Award $award, ?array $quantities = null, array $overrides = []): PurchaseOrder
    {
        return app(SavePurchaseOrder::class)->execute($this->office->officer, $this->orderData($award, $quantities, $overrides), $award);
    }

    public function approvedOrder(PurchaseOrder $order): PurchaseOrder
    {
        app(SubmitPurchaseOrder::class)->execute($this->office->officer, $order);
        $this->approve($order);

        return $order->refresh();
    }

    public function sentOrder(?PurchaseOrder $order = null): PurchaseOrder
    {
        return app(SendPurchaseOrder::class)->execute($this->office->officer, $this->approvedOrder($order ?? $this->order($this->awarded())));
    }

    public function quote(PurchaseRequisition $requisition, int $vendor = 0, string $amount = '8000000'): DirectQuote
    {
        return app(RecordDirectQuote::class)->execute($this->office->officer, $requisition, [
            'vendor_id' => $this->vendors[$vendor]->vendor_id, 'amount' => $amount, 'quoted_at' => now()->toDateString(), 'file' => pdfUpload(),
        ]);
    }

    /** @param list<array{string, string}>|null $lines Jumlah dan harga satuan menurut item PR */
    public function directOrder(PurchaseRequisition $requisition, ?array $lines = null, int $vendor = 0, array $overrides = []): PurchaseOrder
    {
        return app(SavePurchaseOrder::class)->execute($this->office->officer, $this->directData($requisition, $lines, $vendor, $overrides), $requisition);
    }

    /** @param list<array{string, string}>|null $lines */
    public function directData(PurchaseRequisition $requisition, ?array $lines = null, int $vendor = 0, array $overrides = []): array
    {
        return [
            ...$this->orderData(new Award, null, ['lines' => []]), 'vendor_id' => $this->vendors[$vendor]->vendor_id,
            'lines' => $requisition->items()->get()->values()->map(fn ($item, int $index): array => [
                'id' => $item->id, 'quantity' => $lines === null ? $item->quantity : ($lines[$index][0] ?? '0'), 'unit_price' => $lines === null ? $item->estimated_price : ($lines[$index][1] ?? null), 'discount' => '0',
            ])->all(), ...$overrides,
        ];
    }

    /** PR di atas Rp200 juta, sehingga metodenya tender. */
    public function largeRequisition(): PurchaseRequisition
    {
        return $this->requisition([['Laptop', '50', '5000000']]);
    }

    /** @param array<string, mixed> $overrides */
    public function tenderData(array $overrides = [], ?PurchaseRequisition $requisition = null): array
    {
        return $this->packageData([
            'title' => 'Laptop kantor cabang', 'access' => 'open', 'envelope_mode' => 'two', 'objection_days' => 3, 'vendor_ids' => [],
            'evaluator_ids' => [$this->evaluator->id, $this->second->id], 'chair_id' => $this->evaluator->id,
            'registration_deadline' => now()->addDays(4)->toIso8601String(), 'aanwijzing_at' => now()->addDays(2)->toIso8601String(), 'aanwijzing_place' => 'Ruang rapat utama',
            'opening_at' => now()->addDays(7)->addHour()->toIso8601String(), 'announcement_at' => now()->addDays(14)->toIso8601String(), ...$overrides,
        ], isset($overrides['pr_item_ids']) ? null : $requisition ?? $this->largeRequisition());
    }

    /** @param array<string, mixed> $overrides */
    public function tenderDraft(array $overrides = [], ?PurchaseRequisition $requisition = null): SourcingPackage
    {
        return app(SaveTender::class)->execute($this->office->officer, $this->tenderData($overrides, $requisition));
    }

    /**
     * Dipublikasikan, lalu setiap vendor mendaftar.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function tender(array $overrides = [], bool $registers = true): SourcingPackage
    {
        $package = app(PublishPackage::class)->execute($this->office->officer, $this->tenderDraft($overrides));

        foreach ($registers ? $this->vendors : [] as $account) {
            app(RegisterParticipant::class)->execute($account, $package);
        }

        return $package->refresh();
    }

    /**
     * Penawaran masuk dan jadwal pembukaan sudah tiba.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<string>  $prices
     */
    public function tenderClosed(array $overrides = [], array $prices = ['5000000', '4500000', '4800000']): SourcingPackage
    {
        $package = $this->tender($overrides);

        foreach ($prices as $vendor => $price) {
            $this->bid($package, $vendor, [$price], $package->isTwoEnvelope() ? ['technical_files' => [pdfUpload("teknis-{$vendor}.pdf")], 'files' => [pdfUpload("harga-{$vendor}.pdf")]] : []);
        }

        test()->travelTo($package->scheduledAt(ScheduleStage::Opening)->addMinute());

        return $package->refresh();
    }

    /** Kedua anggota panitia mengonfirmasi pembukaan sampul yang sedang menunggu. */
    public function confirm(SourcingPackage $package): SourcingPackage
    {
        foreach ([$this->evaluator, $this->second] as $member) {
            if ($package->members()->where('user_id', $member->id)->value('has_conflict') === null) {
                app(DeclareConflict::class)->execute($member, $package, ['has_conflict' => false, 'note' => null]);
            }

            app(ConfirmOpening::class)->execute($member, $package->refresh());
        }

        return $package->refresh();
    }

    /**
     * Sampul teknis (atau sampul tunggal) terbuka dan kedua anggota panitia sudah menilai.
     *
     * @param  array<int, list<string>>  $scores
     * @param  array<string, mixed>  $overrides
     */
    public function tenderScored(array $scores = [['80', '80'], ['80', '80'], ['60', '60']], array $overrides = []): SourcingPackage
    {
        $package = app(StartEvaluation::class)->execute($this->office->officer, $this->confirm($this->tenderClosed($overrides)));
        $this->score($package, $scores);
        $this->score($package, $scores, $this->second);

        return $package->refresh();
    }

    /**
     * Pada dua sampul, sampul harga peserta yang lulus sudah dibuka. Vendor kedua peringkat 1, vendor ketiga gugur teknis.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function tenderEvaluated(array $overrides = []): SourcingPackage
    {
        $package = $this->tenderScored(overrides: $overrides);

        return $package->isTwoEnvelope()
            ? $this->confirm(app(LockTechnicalEvaluation::class)->execute($this->office->officer, $package))
            : app(LockEvaluation::class)->execute($this->office->officer, $package);
    }

    /** @param array<string, mixed> $overrides */
    public function tenderAwarded(array $overrides = []): SourcingPackage
    {
        $package = $this->propose($this->tenderEvaluated($overrides));
        $this->approve($package);

        return $package->refresh();
    }

    /** @param array<string, mixed> $overrides */
    public function tenderAnnounced(array $overrides = []): SourcingPackage
    {
        return app(AnnounceWinner::class)->execute($this->office->officer, $this->tenderAwarded($overrides))->refresh();
    }

    public function tenderCompleted(?PurchaseRequisition $requisition = null): SourcingPackage
    {
        $package = $this->tenderAnnounced($requisition === null ? [] : ['pr_item_ids' => $requisition->items()->pluck('id')->all()]);
        test()->travelTo($package->tender()->sole()->objection_ends_at->addMinute());

        return app(CompleteTender::class)->execute($this->office->officer, $package)->refresh();
    }
}
