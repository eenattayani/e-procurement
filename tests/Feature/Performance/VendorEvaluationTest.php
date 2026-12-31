<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Performance\Actions\CreateVendorEvaluations;
use App\Domain\Performance\Actions\RefreshEvaluationSuggestions;
use App\Domain\Performance\Actions\SavePerformanceCriteria;
use App\Domain\Performance\Actions\SaveVendorEvaluation;
use App\Domain\Performance\Actions\SubmitVendorEvaluation;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Enums\Grade;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Settings\UpdateSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Depot;
use Tests\Market;

/** Awal triwulan dipilih agar pengiriman dalam 20 hari tetap di triwulan yang sama. */
beforeEach(function () {
    Storage::fake('private');
    test()->travelTo('2027-04-05 03:00:00');
    $this->market = new Market;
    $this->depot = new Depot($this->market);
    $this->officer = $this->market->office->officer;
    $this->vendor = $this->market->vendors[0]->vendor;
});

function evaluate(array $overrides = []): VendorEvaluation
{
    return app(CreateVendorEvaluations::class)->execute(test()->officer, ['period' => '2027-Q2', ...$overrides])->sole();
}

/** @param array<string, string|null|array{0: string, 1: string}> $scores Menurut nama kriteria */
function assess(VendorEvaluation $evaluation, array $scores, $actor = null): VendorEvaluation
{
    $rows = $evaluation->scores()->get()->filter(fn ($row): bool => array_key_exists($row->name, $scores))
        ->mapWithKeys(fn ($row): array => [$row->id => ['score' => ((array) $scores[$row->name])[0] ?? null, 'note' => ((array) $scores[$row->name])[1] ?? null]])->all();

    return app(SaveVendorEvaluation::class)->execute($actor ?? test()->officer, $evaluation, ['scores' => $rows, 'recommendation' => null]);
}

it('memasang kriteria bawaan sesuai PRD', function () {
    expect(PerformanceCriterion::query()->scopes('active')->pluck('weight', 'name')->all())
        ->toBe(['Kualitas' => '30.0000', 'Ketepatan waktu' => '25.0000', 'Harga' => '15.0000', 'Kepatuhan' => '15.0000', 'Pelayanan' => '15.0000']);
});

it('mengusulkan kualitas dan ketepatan waktu dari penerimaan', function () {
    $order = $this->depot->order();
    // Datang tepat waktu: 10 kursi, 2 ditolak. Meja menyusul terlambat dan semuanya baik.
    $this->depot->posted($order, ['10', '0'], ['8']);
    $this->travelTo('2027-05-10 03:00:00');
    $this->depot->posted($order->refresh(), ['0', '4']);
    $this->travelTo('2027-07-02 03:00:00');

    $scores = evaluate()->scores()->get()->keyBy('name');
    expect($scores['Kualitas']->suggested_score)->toBe('90.0000')->and($scores['Kualitas']->suggestion_basis)->toContain('1 dari 2')
        ->and($scores['Ketepatan waktu']->suggested_score)->toBe('50.0000')->and($scores['Ketepatan waktu']->suggestion_basis)->toContain('1 dari 2 pengiriman')
        ->and($scores['Kualitas']->score)->toBe('90.0000')->and($scores['Harga']->score)->toBeNull();
});

it('menghitung barang retur sebagai tidak sesuai dan PO tanpa pengiriman sebagai terlambat', function () {
    $receipt = $this->depot->posted($this->depot->order(), ['10', '4']);
    app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $receipt->items()->firstOrFail(), ['quantity' => '5', 'reason' => 'Cacat', 'returned_at' => now()->toDateString()]);
    $this->depot->order();
    $this->travelTo('2027-07-02 03:00:00');

    $scores = evaluate()->scores()->get()->keyBy('name');
    expect($scores['Kualitas']->suggested_score)->toBe('75.0000')->and($scores['Ketepatan waktu']->suggested_score)->toBe('50.0000')
        ->and($scores['Ketepatan waktu']->suggestion_basis)->toContain('1 PO lewat jadwal');
});

it('menghitung nilai akhir berbobot dan grade', function () {
    $this->depot->posted($this->depot->order());
    $this->travelTo('2027-07-02 03:00:00');
    $evaluation = evaluate();
    expect($evaluation->total_score)->toBeNull();

    // 30 + 25 + 0,15 x (80 + 70 + 61,5) = 86,725
    $evaluation = assess($evaluation, ['Harga' => '80', 'Kepatuhan' => '70', 'Pelayanan' => '61.50']);
    expect($evaluation->total_score)->toBe('86.7250')->and($evaluation->grade)->toBe(Grade::A);

    expect(Grade::fromScore('85'))->toBe(Grade::A)->and(Grade::fromScore('84.9999'))->toBe(Grade::B)->and(Grade::fromScore('55'))->toBe(Grade::C)->and(Grade::fromScore('54.99'))->toBe(Grade::D);
    app(UpdateSettings::class)->execute(superAdmin(), ['performance.grade_a' => 95]);
    expect(Grade::fromScore('90'))->toBe(Grade::B);
});

it('mewajibkan alasan bila nilai berbeda dari usulan', function () {
    $this->depot->posted($this->depot->order());
    $this->travelTo('2027-07-02 03:00:00');
    $evaluation = evaluate();

    expect(fn () => assess($evaluation, ['Kualitas' => '60']))->toThrow(ValidationException::class, 'berbeda dari usulan')
        ->and(fn () => assess($evaluation, ['Harga' => '101']))->toThrow(ValidationException::class)
        ->and($evaluation->scores()->where('name', 'Kualitas')->value('score'))->toBe('100.0000');
    assess($evaluation, ['Kualitas' => ['60', 'Kemasan sering rusak']]);
    expect($evaluation->scores()->where('name', 'Kualitas')->value('score'))->toBe('60.0000');
});

it('hanya menilai periode yang berakhir dan vendor yang bertransaksi, satu kali per periode', function () {
    $this->depot->posted($this->depot->order());

    expect(fn () => evaluate())->toThrow(ValidationException::class, 'sudah berakhir');
    $this->travelTo('2027-07-02 03:00:00');
    expect(fn () => evaluate(['vendor_id' => $this->market->vendors[1]->vendor_id]))->toThrow(BusinessRuleException::class, 'tidak memiliki PO')
        ->and(fn () => evaluate(['period' => '2027-Q1']))->toThrow(BusinessRuleException::class, 'Tidak ada vendor');
    evaluate();
    expect(fn () => evaluate())->toThrow(BusinessRuleException::class, 'sudah memiliki penilaian')->and(VendorEvaluation::query()->count())->toBe(1);
});

it('melewati persetujuan, dan penilai tidak dapat menyetujui sendiri', function () {
    $this->depot->posted($this->depot->order());
    $this->travelTo('2027-07-02 03:00:00');
    $evaluation = evaluate();
    $manager = $this->market->office->manager;
    $other = internalUser(RoleName::ProcurementManager);

    expect(fn () => app(SubmitVendorEvaluation::class)->execute($this->officer, $evaluation))->toThrow(BusinessRuleException::class, 'Lengkapi nilai Harga');
    // Manajer yang ikut mengubah nilai tidak boleh menyetujuinya.
    $evaluation = assess($evaluation, ['Harga' => '80', 'Kepatuhan' => '80', 'Pelayanan' => '80'], $manager);
    $evaluation = app(SubmitVendorEvaluation::class)->execute($this->officer, $evaluation);
    expect(Gate::forUser($manager)->allows('decide', $evaluation->approvalRequests()->sole()))->toBeFalse()
        ->and(fn () => assess($evaluation, ['Harga' => '10']))->toThrow(AuthorizationException::class);

    decide($other, $evaluation, ApprovalDecision::Revise, 'Tinjau pelayanan');
    expect($evaluation->refresh()->status)->toBe(EvaluationStatus::Draft);
    app(SubmitVendorEvaluation::class)->execute($this->officer, assess($evaluation, ['Pelayanan' => '60']));
    // Nilainya masih terpakai walau petugas yang terakhir menyimpan (AUDIT A-02).
    expect(fn () => decide($manager, $evaluation))->toThrow(AuthorizationException::class);
    decide($other, $evaluation);
    expect($evaluation->refresh()->status)->toBe(EvaluationStatus::Final)->and($evaluation->finalized_at)->not->toBeNull()
        ->and(fn () => app(SubmitVendorEvaluation::class)->execute($this->officer, $evaluation))->toThrow(AuthorizationException::class);
});

it('menghitung ulang usulan tanpa menimpa nilai penilai', function () {
    $order = $this->depot->order();
    $this->depot->posted($order, ['5', '0']);
    $this->travelTo('2027-07-02 03:00:00');
    $evaluation = assess(evaluate(), ['Ketepatan waktu' => ['70', 'Ada kelonggaran']]);
    $this->depot->posted($order->refresh(), ['5', '4'], ['0'], ['received_at' => '2027-06-20']);

    app(RefreshEvaluationSuggestions::class)->execute($this->officer, $evaluation);
    $scores = $evaluation->scores()->get()->keyBy('name');
    expect($scores['Kualitas']->score)->toBe('66.6700')->and($scores['Ketepatan waktu']->suggested_score)->toBe('50.0000')->and($scores['Ketepatan waktu']->score)->toBe('70.0000');
});

it('menjaga bobot kriteria dan riwayat penilaian lama', function () {
    $this->depot->posted($this->depot->order());
    $this->travelTo('2027-07-02 03:00:00');
    $evaluation = evaluate();
    $save = app(SavePerformanceCriteria::class);
    $quality = PerformanceCriterion::query()->where('name', 'Kualitas')->sole();
    $rows = [['id' => $quality->id, 'name' => 'Mutu', 'weight' => '70', 'source' => 'quality'], ['name' => 'Harga', 'weight' => '30', 'source' => 'manual']];

    expect(fn () => $save->execute(superAdmin(), [['name' => 'Mutu', 'weight' => '99', 'source' => 'manual']]))->toThrow(ValidationException::class, '100%')
        ->and(fn () => $save->execute($this->officer, $rows))->toThrow(AuthorizationException::class);
    $save->execute(superAdmin(), $rows);
    expect(PerformanceCriterion::query()->scopes('active')->pluck('name')->all())->toBe(['Mutu', 'Harga'])->and(PerformanceCriterion::query()->count())->toBe(5)
        ->and($evaluation->scores()->pluck('weight')->all())->toBe(['30.0000', '25.0000', '15.0000', '15.0000', '15.0000']);
});

it('menolak peran tanpa izin, akun vendor, dan modul yang mati', function () {
    $this->depot->posted($this->depot->order());
    $this->travelTo('2027-07-02 03:00:00');
    $evaluation = evaluate();

    foreach ([RoleName::Finance, RoleName::Requester, RoleName::SuperAdmin, RoleName::Warehouse] as $role) {
        expect(Gate::forUser(internalUser($role))->allows('view', $evaluation))->toBeFalse($role->value);
    }

    expect(Gate::forUser($this->market->vendors[0])->allows('view', $evaluation))->toBeFalse()->and(Gate::forUser($this->market->vendors[0])->allows('viewAny', VendorEvaluation::class))->toBeFalse()
        ->and(Gate::forUser(internalUser(RoleName::Auditor))->allows('view', $evaluation))->toBeTrue()
        ->and(fn () => app(CreateVendorEvaluations::class)->execute(internalUser(RoleName::Management), ['period' => '2027-Q2']))->toThrow(AuthorizationException::class);
    app(SetModuleState::class)->execute(superAdmin(), Module::VendorPerformance, false);
    expect(fn () => assess($evaluation, ['Harga' => '80']))->toThrow(ModuleDisabledException::class);
});

it('menghitung batas periode', function (string $key, string $start, string $end, string $previous) {
    $period = EvaluationPeriod::parse($key);
    expect([$period->start()->toDateString(), $period->end()->toDateString(), $period->previous()->key()])->toBe([$start, $end, $previous]);
})->with([['2027-Q1', '2027-01-01', '2027-03-31', '2026-Q4'], ['2027-S2', '2027-07-01', '2027-12-31', '2027-S1'], ['2028', '2028-01-01', '2028-12-31', '2027']]);

it('mengikuti pengaturan jenis periode', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['performance.period' => 'semester']);
    expect(array_key_first(EvaluationPeriod::options()))->toBe('2026-S2');
});
