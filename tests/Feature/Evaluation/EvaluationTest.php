<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Evaluation\Actions\AssignEvaluators;
use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Evaluation\Actions\ProposeAward;
use App\Domain\Evaluation\Actions\SaveScores;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    $this->market = new Market;
    $this->officer = $this->market->office->officer;
});

it('menghitung hasil dari dua evaluator sesuai contoh manual', function () {
    $second = internalUser(RoleName::TenderCommittee);
    $package = $this->market->opened(overrides: ['evaluator_ids' => [$this->market->evaluator->id, $second->id]]);
    $this->market->score($package, [['90', '80'], ['75', '70'], ['95', '90']]);
    expect(fn () => app(LockEvaluation::class)->execute($this->officer, $package))->toThrow(BusinessRuleException::class, "{$second->name} belum mengisi");

    $this->market->score($package, [['80', '90'], ['70', '75'], ['85', '80']], $second);
    app(LockEvaluation::class)->execute($this->officer, $package);

    $results = $package->results()->get()->keyBy('participant_id');
    $of = fn (int $vendor) => $results[$this->market->participant($package, $vendor)->id];
    expect($of(0)->technical_score)->toBe('85.0000')->and($of(0)->final_score)->toBe('87.2759')->and($of(0)->rank)->toBe(2)
        ->and($of(1)->technical_score)->toBe('72.5000')->and($of(1)->final_score)->toBe('83.5000')->and($of(1)->rank)->toBe(3)
        ->and($of(2)->technical_score)->toBe('88.0000')->and($of(2)->final_score)->toBe('90.1050')->and($of(2)->rank)->toBe(1);

    expect(fn () => $this->market->score($package, [['100', '100']]))->toThrow(BusinessRuleException::class, 'sudah dikunci');
});

it('mewajibkan pernyataan bebas konflik dan mengabaikan evaluator yang berkonflik', function () {
    $conflicted = internalUser(RoleName::TenderCommittee);
    $package = $this->market->opened(overrides: ['evaluator_ids' => [$this->market->evaluator->id, $conflicted->id]]);
    $scores = fn ($user) => fn () => app(SaveScores::class)->execute($user, $package, $this->market->participant($package, 0)->id, []);

    expect($scores($this->market->evaluator))->toThrow(BusinessRuleException::class, 'konflik kepentingan')
        ->and(fn () => app(DeclareConflict::class)->execute($conflicted, $package, ['has_conflict' => true, 'note' => null]))->toThrow(ValidationException::class);

    app(DeclareConflict::class)->execute($conflicted, $package, ['has_conflict' => true, 'note' => 'Saudara pemilik']);
    expect($scores($conflicted))->toThrow(BusinessRuleException::class)
        ->and(fn () => app(DeclareConflict::class)->execute($conflicted, $package, ['has_conflict' => false]))->toThrow(BusinessRuleException::class);

    $this->market->score($package, [['80', '80'], ['80', '80'], ['80', '80']]);
    app(LockEvaluation::class)->execute($this->officer, $package);
    expect($package->results()->whereNotNull('rank')->count())->toBe(3);
});

it('hanya evaluator yang ditugaskan dapat menilai, dan nilainya tertutup sampai dikunci', function () {
    $second = internalUser(RoleName::TenderCommittee);
    $package = $this->market->opened(overrides: ['evaluator_ids' => [$this->market->evaluator->id, $second->id]]);
    $this->market->score($package, [['80', '80']]);
    $score = EvaluationScore::query()->firstOrFail();

    foreach ([$this->officer, superAdmin(), internalUser(RoleName::TenderCommittee), $this->market->office->manager] as $user) {
        expect(fn () => app(DeclareConflict::class)->execute($user, $package, ['has_conflict' => false]))->toThrow(AuthorizationException::class)
            ->and($user->can('view', $score))->toBeFalse();
    }

    expect($this->market->evaluator->can('view', $score))->toBeTrue()->and($second->can('view', $score))->toBeFalse()
        ->and($this->market->vendors[0]->can('view', $score))->toBeFalse();
});

it('memvalidasi nilai dan alasan gugur', function () {
    $package = $this->market->opened();
    expect(fn () => $this->market->score($package, [['101', '80']]))->toThrow(ValidationException::class)
        ->and(fn () => $this->market->score($package, [['80', '']]))->toThrow(ValidationException::class);

    $criterion = $package->criteria()->get();
    $rows = [$criterion[0]->id => ['passed' => false, 'note' => ''], $criterion[1]->id => ['score' => '80'], $criterion[2]->id => ['score' => '80']];
    expect(fn () => app(SaveScores::class)->execute($this->market->evaluator, $package, $this->market->participant($package, 0)->id, $rows))->toThrow(ValidationException::class);
    expect(EvaluationScore::query()->count())->toBe(0);
});

it('menggugurkan peserta administrasi dan nilai teknis di bawah minimum', function () {
    $package = $this->market->opened();
    $this->market->score($package, [['90', '90'], ['passed' => false, 'scores' => ['95', '95']], ['60', '60']]);
    app(LockEvaluation::class)->execute($this->officer, $package);
    $results = $package->results()->pluck('rank', 'participant_id');
    expect($results[$this->market->participant($package, 0)->id])->toBe(1)
        ->and($results[$this->market->participant($package, 1)->id])->toBeNull()->and($results[$this->market->participant($package, 2)->id])->toBeNull()
        ->and(fn () => $this->market->propose($package, 1))->toThrow(ValidationException::class);
});

it('mengusulkan pemenang, meminta alasan bila bukan peringkat 1, dan membatasi penyetujunya', function () {
    $package = $this->market->evaluated();
    expect(fn () => $this->market->propose($package, 0))->toThrow(ValidationException::class);

    $this->market->propose($package, 0, 'Garansi lebih panjang');
    $request = $package->approvalRequests()->sole();
    expect($package->refresh()->status)->toBe(SourcingStatus::AwardApproval)
        ->and($request->amount)->toBe('58000000.00')
        ->and($this->officer->can('decide', $request))->toBeFalse()->and($this->market->office->manager->can('decide', $request))->toBeTrue();

    Notification::fake();
    decide($this->market->office->manager, $package, ApprovalDecision::Revise, 'Pilih yang lebih murah');
    expect($package->refresh()->status)->toBe(SourcingStatus::Evaluation)->and($package->awards()->sole()->status)->toBe(AwardStatus::Rejected);
    Notification::assertNothingSentTo($this->market->vendors[0]);

    $this->market->propose($package);
    decide($this->market->office->manager, $package);
    $winner = $package->awards()->where('status', AwardStatus::Approved)->sole();
    expect($package->refresh()->status)->toBe(SourcingStatus::Awarded)->and($winner->vendor_id)->toBe($this->market->vendors[1]->vendor_id)->and($winner->total)->toBe('52600000.00');

    $result = fn (int $vendor, string $text) => Notification::assertSentTo($this->market->vendors[$vendor], TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::RfqResult && $sent->data['hasil'] === $text
        && ! str_contains(json_encode($sent->data), $this->market->vendors[1 - min($vendor, 1)]->vendor->name));
    $result(1, 'Terpilih');
    $result(0, 'Belum terpilih');
});

it('tidak membiarkan pembuat paket menyetujui pemenangnya', function () {
    $manager = $this->market->office->manager;
    $this->market->office->officer = $manager;
    $another = internalUser(RoleName::ProcurementManager);
    $package = $this->market->propose($this->market->evaluated());
    expect($manager->can('decide', $package->approvalRequests()->sole()))->toBeFalse()->and($another->can('decide', $package->approvalRequests()->sole()))->toBeTrue();
});

it('memeriksa ulang kelayakan pemenang saat diusulkan dan disetujui', function () {
    $package = $this->market->propose($this->market->evaluated());
    $this->market->vendors[1]->vendor->forceFill(['status' => VendorStatus::Blacklisted])->save();
    expect(fn () => decide($this->market->office->manager, $package))->toThrow(BusinessRuleException::class, 'tidak dapat diundang')
        ->and($package->refresh()->status)->toBe(SourcingStatus::AwardApproval)
        ->and($package->awards()->sole()->status)->toBe(AwardStatus::Proposed);
});

it('menetapkan pemenang per item dan mengembalikan item tanpa peserta lulus', function () {
    $requisition = $this->market->requisition([['Laptop', '10', '5000000'], ['Printer', '4', '2000000'], ['Kamera', '1', '3000000']]);
    $package = $this->market->opened([['5000000', '1800000', null], ['4500000', '1900000', null], ['4800000', null, null]], ['award_mode' => 'item'], $requisition);
    $this->market->score($package, [['80', '80'], ['80', '80'], ['80', '80']]);
    app(LockEvaluation::class)->execute($this->officer, $package);
    [$laptop, $printer] = $package->items()->pluck('id')->all();

    // Setiap item yang memiliki peserta lulus wajib dipilih pemenangnya.
    expect(fn () => $this->market->propose($package, [$laptop => 1]))->toThrow(ValidationException::class);
    $this->market->propose($package, [$laptop => 1, $printer => 0]);
    $this->market->approve($package);

    expect($package->awards()->orderBy('total')->pluck('total')->all())->toBe(['7200000.00', '45000000.00'])
        ->and($requisition->items()->pluck('sourced_quantity')->all())->toBe(['10.0000', '4.0000', '0.0000'])
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::InSourcing);
});

it('menilai dengan metode harga terendah tanpa kriteria teknis', function () {
    $package = $this->market->opened(overrides: ['evaluation_method' => 'lowest_price', 'technical_criteria' => []]);
    expect($package->price_weight)->toBe('100.0000');
    $this->market->score($package, [[], [], []]);
    app(LockEvaluation::class)->execute($this->officer, $package);
    expect($package->results()->where('rank', 1)->sole()->participant_id)->toBe($this->market->participant($package, 1)->id);
});

it('mengganti evaluator hanya selama belum menilai', function () {
    $package = $this->market->opened();
    $new = internalUser(RoleName::TenderCommittee);
    app(AssignEvaluators::class)->execute($this->officer, $package, [$this->market->evaluator->id, $new->id]);
    $this->market->score($package, [['80', '80']]);
    expect(fn () => app(AssignEvaluators::class)->execute($this->officer, $package, [$new->id]))->toThrow(BusinessRuleException::class, 'sudah menilai')
        ->and(fn () => app(AssignEvaluators::class)->execute($this->officer, $package, [$this->market->evaluator->id, $this->market->office->requester->id]))->toThrow(BusinessRuleException::class, 'tidak berhak menilai');
});

it('tidak mengusulkan pemenang sebelum evaluasi dikunci', function () {
    $package = $this->market->opened();
    expect(fn () => app(ProposeAward::class)->execute($this->officer, $package, ['winners' => [0 => 1]]))->toThrow(BusinessRuleException::class, 'Kunci hasil evaluasi');
});
