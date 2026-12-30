<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Evaluation\Actions\AssignEvaluators;
use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Evaluation\Actions\SaveScores;
use App\Domain\Sourcing\Actions\CloseDuePackages;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\OpenBids;
use App\Domain\Sourcing\Actions\StartNegotiation;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\BidEnvelope;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\OfferComparison;
use App\Domain\Sourcing\SealedBidReader;
use App\Domain\Tendering\Actions\ConfirmOpening;
use App\Domain\Tendering\Actions\LockTechnicalEvaluation;
use App\Domain\Tendering\Actions\StartEvaluation;
use App\Domain\Tendering\Enums\OpeningStatus;
use App\Domain\Tendering\Models\BidOpening;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
    $this->envelope = fn (SourcingPackage $package, int $vendor, EnvelopeKind $kind): BidEnvelope => BidEnvelope::query()->where('kind', $kind)
        ->whereHas('bid', fn ($bid) => $bid->where('participant_id', $this->market->participant($package, $vendor)->id))->latest('id')->firstOrFail();
    $this->clear = fn (SourcingPackage $package, $member) => app(DeclareConflict::class)->execute($member, $package, ['has_conflict' => false, 'note' => null]);
});

it('memerlukan dua anggota panitia yang berbeda dan bebas konflik', function () {
    $package = $this->market->tenderClosed();
    [$first, $second] = [$this->market->evaluator, $this->market->second];
    $confirm = fn ($actor) => fn () => app(ConfirmOpening::class)->execute($actor, $package->refresh());

    expect($confirm($this->market->office->officer))->toThrow(AuthorizationException::class)
        ->and($confirm(internalUser(RoleName::TenderCommittee)))->toThrow(AuthorizationException::class)
        ->and($confirm(superAdmin()))->toThrow(AuthorizationException::class)
        ->and($confirm($first))->toThrow(BusinessRuleException::class, 'bebas konflik');

    ($this->clear)($package, $first);
    expect($confirm($first)()->status)->toBe(OpeningStatus::Pending)->and($package->refresh()->status)->toBe(SourcingStatus::SubmissionClosed)
        ->and(BidEnvelope::query()->whereNotNull('opened_at')->count())->toBe(0)
        ->and($confirm($first))->toThrow(BusinessRuleException::class, 'anggota panitia lain')
        // Petugas tidak dapat memotong jalur lewat pembukaan RFQ.
        ->and(fn () => app(OpenBids::class)->execute($this->market->office->officer, $package))->toThrow(BusinessRuleException::class);

    ($this->clear)($package, $second);
    $opening = $confirm($second)();
    expect($opening->status)->toBe(OpeningStatus::Completed)->and($package->refresh()->status)->toBe(SourcingStatus::Opened)
        ->and(Storage::disk('private')->get($opening->minutes()->sole()->path))->toStartWith('%PDF')
        ->and($opening->confirmations()->pluck('user_id')->all())->toBe([$first->id, $second->id])
        ->and($confirm($first))->toThrow(BusinessRuleException::class);
});

it('tidak menghitung konfirmasi anggota yang kemudian berkonflik', function () {
    $package = $this->market->tenderClosed();
    $third = internalUser(RoleName::TenderCommittee);
    app(AssignEvaluators::class)->execute($this->market->office->officer, $package, [$this->market->evaluator->id, $this->market->second->id, $third->id], $this->market->evaluator->id);
    foreach ([$this->market->evaluator, $this->market->second, $third] as $member) {
        ($this->clear)($package, $member);
    }

    app(ConfirmOpening::class)->execute($this->market->evaluator, $package->refresh());
    app(DeclareConflict::class)->execute($this->market->evaluator, $package, ['has_conflict' => true, 'note' => 'Kerabat bekerja di peserta']);
    expect(app(ConfirmOpening::class)->execute($this->market->second, $package->refresh())->status)->toBe(OpeningStatus::Pending)
        ->and(app(ConfirmOpening::class)->execute($third, $package->refresh())->status)->toBe(OpeningStatus::Completed);
});

it('tidak dapat dibuka sebelum jadwal pembukaan atau tanpa penawaran', function () {
    $package = $this->market->tender();
    ($this->clear)($package, $this->market->evaluator);
    $confirm = fn () => app(ConfirmOpening::class)->execute($this->market->evaluator, $package->refresh());
    $this->travelTo($package->submission_deadline->addMinute());
    expect(app(CloseDuePackages::class)->execute())->toBe(1)->and($package->refresh()->status)->toBe(SourcingStatus::SubmissionClosed)->and($confirm)->toThrow(BusinessRuleException::class, 'baru dapat dibuka setelah');

    $this->travel(2)->hours();
    expect($confirm)->toThrow(BusinessRuleException::class, 'Tidak ada penawaran yang masuk');
    app(FailPackage::class)->execute($this->market->office->officer, $package, SourcingStatus::Failed, 'Tidak ada peminat');
    expect($package->refresh()->status)->toBe(SourcingStatus::Failed);
});

it('menjaga sampul harga tetap tersegel bagi semua orang sampai evaluasi teknis dikunci', function () {
    $package = $this->market->tenderScored();
    $officer = $this->market->office->officer;
    $price = ($this->envelope)($package, 1, EnvelopeKind::Price);
    $technical = ($this->envelope)($package, 1, EnvelopeKind::Technical);
    $priceFile = $price->files()->sole();

    expect($technical->opened_at)->not->toBeNull()->and($technical->delivery_days)->toBe(14)->and($technical->files()->sole()->original_name)->toBe('teknis-1.pdf')
        ->and($price->opened_at)->toBeNull()->and(BidItemPrice::query()->count())->toBe(0)->and(app(LatestOffers::class)->prices($package))->toBe([])
        ->and($officer->can('download', $technical->files()->sole()))->toBeTrue();

    foreach ([superAdmin(), $officer, $this->market->office->manager, $this->market->evaluator, internalUser(RoleName::Auditor)] as $user) {
        expect($user->can('view', $price))->toBeFalse()->and($user->can('download', $priceFile))->toBeFalse()
            ->and(fn () => app(SealedBidReader::class)->file($user, $priceFile->load('owner')))->toThrow(AuthorizationException::class);
        actingInAdmin($user);
        $this->get($priceFile->url())->assertNotFound();
    }

    // Sekalipun waktu buka ditulis paksa, pembaca segel tetap menolak.
    $price->forceFill(['opened_at' => now()]);
    expect(fn () => app(SealedBidReader::class)->opened($price))->toThrow(AuthorizationException::class, 'evaluasi teknis')
        ->and(collect(app(OfferComparison::class)->build($package)['offers'])->pluck('is_price_open')->unique()->all())->toBe([false])
        ->and(fn () => app(ConfirmOpening::class)->execute($this->market->evaluator, $package))->toThrow(BusinessRuleException::class, 'setelah evaluasi teknis dikunci')
        ->and(fn () => app(LockEvaluation::class)->execute($officer, $package))->toThrow(BusinessRuleException::class, 'dua sampul');

    foreach (DB::select('SHOW TABLES') as $row) {
        $content = json_encode(DB::table(array_values((array) $row)[0])->get(), JSON_UNESCAPED_SLASHES);
        expect($content)->not->toContain('harga-1.pdf', '225000000');
    }
});

it('membuka sampul harga hanya untuk peserta yang lulus teknis lalu menetapkan peringkat', function () {
    $package = $this->market->tenderScored();
    app(LockTechnicalEvaluation::class)->execute($this->market->office->officer, $package);
    expect($package->refresh()->evaluation_locked_at)->toBeNull()->and($package->technical_locked_at)->not->toBeNull()
        ->and(fn () => $this->market->propose($package))->toThrow(BusinessRuleException::class);
    $package = $this->market->confirm($package);

    [$a, $b, $c] = array_map(fn (int $vendor): int => $this->market->participant($package, $vendor)->id, [0, 1, 2]);
    $results = $package->results()->get()->keyBy('participant_id');
    expect(array_keys(app(LatestOffers::class)->prices($package)))->toEqualCanonicalizing([$a, $b])
        ->and(($this->envelope)($package, 2, EnvelopeKind::Price)->opened_at)->toBeNull()
        ->and($results[$b]->rank)->toBe(1)->and($results[$a]->rank)->toBe(2)->and($results[$c]->rank)->toBeNull()->and($results[$c]->technical_passed)->toBeFalse()
        ->and($package->evaluation_locked_at)->not->toBeNull()
        ->and($this->market->office->officer->can('download', ($this->envelope)($package, 2, EnvelopeKind::Price)->files()->sole()))->toBeFalse()
        ->and($this->market->office->officer->can('download', ($this->envelope)($package, 1, EnvelopeKind::Price)->files()->sole()))->toBeTrue()
        ->and(BidOpening::query()->where('status', OpeningStatus::Completed)->pluck('envelope_kind')->all())->toBe([EnvelopeKind::Technical, EnvelopeKind::Price]);
    // Tetap tersegel sesudah pembukaan, juga di audit.
    expect(AuditEntry::query()->pluck('properties')->toJson())->not->toContain('240000000');
});

it('menahan sampul harga bila tidak ada yang lulus teknis', function () {
    $package = $this->market->tenderScored([['50', '50'], ['60', '60'], ['60', '60']]);
    app(LockTechnicalEvaluation::class)->execute($this->market->office->officer, $package);
    expect(fn () => $this->market->confirm($package))->toThrow(BusinessRuleException::class, 'Tidak ada peserta yang lulus')
        ->and(BidEnvelope::query()->where('kind', EnvelopeKind::Price)->whereNotNull('opened_at')->count())->toBe(0);
});

it('mengunci evaluasi teknis hanya bila penilaian lengkap dan panitia bebas konflik cukup', function () {
    $package = app(StartEvaluation::class)->execute($this->market->evaluator, $this->market->confirm($this->market->tenderClosed()));
    $lock = fn ($actor = null) => fn () => app(LockTechnicalEvaluation::class)->execute($actor ?? $this->market->office->officer, $package->refresh());
    expect($lock())->toThrow(BusinessRuleException::class, 'belum menyelesaikan penilaian')->and($lock($this->market->evaluator))->toThrow(AuthorizationException::class);

    $this->market->score($package, [['80', '80'], ['80', '80'], ['80', '80']]);
    app(DeclareConflict::class)->execute($this->market->second, $package, ['has_conflict' => true, 'note' => 'Kerabat']);
    expect($lock())->toThrow(BusinessRuleException::class, 'Minimal 2 anggota panitia');

    app(AssignEvaluators::class)->execute($this->market->office->officer, $package, [$this->market->evaluator->id, $this->market->second->id, ($third = internalUser(RoleName::TenderCommittee))->id], $third->id);
    $this->market->score($package, [['80', '80'], ['80', '80'], ['80', '80']], $third);
    expect($lock()()->technical_locked_at)->not->toBeNull()->and($lock())->toThrow(BusinessRuleException::class, 'sudah dikunci');
    $criterion = $package->criteria()->where('stage', 'technical')->firstOrFail();
    expect(fn () => app(SaveScores::class)->execute($third, $package->refresh(), $this->market->participant($package, 0)->id, [$criterion->id => ['score' => '10']]))->toThrow(BusinessRuleException::class);
});

it('membuka satu sampul sekaligus dan mengunci hasil lewat evaluasi biasa', function () {
    $package = $this->market->tenderEvaluated(['envelope_mode' => 'single']);
    expect(BidOpening::query()->sole()->envelope_kind)->toBe(EnvelopeKind::Single)->and($package->refresh()->evaluation_locked_at)->not->toBeNull()
        ->and($package->results()->where('rank', 1)->sole()->participant_id)->toBe($this->market->participant($package, 1)->id);
});

it('hanya memuat sampul harga pada negosiasi dan tetap dibuka dua orang', function () {
    $package = $this->market->tenderEvaluated();
    app(StartNegotiation::class)->execute($this->market->office->officer, $package, ['participant_ids' => [$this->market->participant($package, 0)->id, $this->market->participant($package, 1)->id], 'deadline' => now()->addDays(2)->toIso8601String()]);
    $bid = $this->market->bid($package->refresh(), 0, ['4000000'], ['delivery_days' => null]);
    expect($bid->envelopes()->pluck('kind')->all())->toBe([EnvelopeKind::Price])
        ->and(fn () => $this->market->bid($package, 1, ['4000000'], ['technical_files' => [pdfUpload()]]))->toThrow(BusinessRuleException::class, 'tidak memakai sampul teknis')
        ->and(fn () => app(ConfirmOpening::class)->execute($this->market->evaluator, $package))->toThrow(BusinessRuleException::class, 'baru dapat dibuka setelah')
        ->and(fn () => $this->market->propose($package))->toThrow(BusinessRuleException::class);

    $this->travel(3)->days();
    $package = $this->market->confirm($package);
    expect($package->status)->toBe(SourcingStatus::Evaluation)->and($package->results()->where('rank', 1)->sole()->participant_id)->toBe($this->market->participant($package, 0)->id)
        ->and(BidOpening::query()->count())->toBe(3);
});

it('menyimpan berkas sampul terpisah dan mempertahankan pilihan lama per sampul', function () {
    $package = $this->market->tender();
    $files = fn (array $names, string $field) => [$field => array_map(pdfUpload(...), $names)];
    $bid = $this->market->bid($package, 0, ['5000000'], [...$files(['t.pdf'], 'technical_files'), ...$files(['h.pdf'], 'files')]);
    $own = collect(app(SealedBidReader::class)->forVendor($this->market->vendors[0], $bid)['files'])->pluck('uuid', 'kind');
    // UUID berkas harga di isian teknis tidak memindahkan harga ke sampul teknis.
    $next = $this->market->bid($package, 0, ['4900000'], ['keep_technical_files' => [$own['technical'], $own['price']], 'keep_files' => [$own['price']]]);
    expect(collect(app(SealedBidReader::class)->forVendor($this->market->vendors[0], $next)['files'])->map(fn (array $file): string => "{$file['kind']}:{$file['name']}")->all())->toBe(['technical:t.pdf', 'price:h.pdf'])
        ->and(PrivateFile::query()->where('is_sealed', true)->where('original_name', 'like', '%.pdf')->whereIn('original_name', ['t.pdf', 'h.pdf'])->count())->toBe(0);
});
