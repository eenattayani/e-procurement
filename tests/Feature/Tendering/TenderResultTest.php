<?php

use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Master\Models\Holiday;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\ReissuePackage;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Actions\AnnounceWinner;
use App\Domain\Tendering\Actions\CompleteDueTenders;
use App\Domain\Tendering\Actions\CompleteTender;
use App\Domain\Tendering\Actions\RecordGuarantee;
use App\Domain\Tendering\Actions\RespondObjection;
use App\Domain\Tendering\Actions\SettleGuarantee;
use App\Domain\Tendering\Actions\SubmitObjection;
use App\Domain\Tendering\Enums\GuaranteeStatus;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Tendering\Models\TenderObjection;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    // Rabu, agar hitungan hari kerja tidak bergantung pada tanggal menjalankan test.
    $this->travelTo(Carbon::parse('2027-03-03 02:00:00', 'UTC'));
    $this->market = new Market;
    $this->officer = $this->market->office->officer;
    $this->object = fn (SourcingPackage $package, int $vendor, array $data = ['content' => 'Pemenang tidak memenuhi spesifikasi.']): TenderObjection => app(SubmitObjection::class)->execute($this->market->vendors[$vendor], $package, $data);
    $this->respond = fn (TenderObjection $objection, bool $accepted, $actor = null) => app(RespondObjection::class)->execute($actor ?? $this->officer, $objection, ['accepted' => $accepted, 'response' => 'Hasil pemeriksaan ulang.']);
});

it('merahasiakan hasil sampai diumumkan, lalu hanya menyebut nama pemenang', function () {
    $package = $this->market->tenderAwarded();
    expect($package->status)->toBe(SourcingStatus::Awarded)->and($package->vendorStatus())->toBe(SourcingStatus::Evaluation)
        ->and(fn () => app(AnnounceWinner::class)->execute($this->market->evaluator, $package))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CompleteTender::class)->execute($this->officer, $package))->toThrow(BusinessRuleException::class, 'Umumkan pemenang');

    Notification::fake();
    $package = app(AnnounceWinner::class)->execute($this->officer, $package)->refresh();
    $winner = $this->market->vendors[1]->vendor->name;
    foreach ([0 => 'Belum terpilih', 1 => 'Terpilih', 2 => 'Belum terpilih'] as $vendor => $result) {
        Notification::assertSentTo($this->market->vendors[$vendor], TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::TenderAnnounced
            && $sent->data['pemenang'] === $winner && $sent->data['hasil'] === $result && ! str_contains((string) json_encode($sent->data), '225'));
    }
    expect($package->status)->toBe(SourcingStatus::Objection)->and($package->vendorStatus())->toBe(SourcingStatus::Objection);
});

it('menghitung masa sanggah dalam hari kerja dan melewati hari libur', function () {
    $package = $this->market->tenderAwarded();
    // Kamis. Jumat libur, lalu akhir pekan, sehingga hari kerja ketiga adalah Rabu.
    $this->travelTo(Carbon::parse('2027-04-01 03:00:00', 'UTC'));
    Holiday::query()->create(['date' => '2027-04-02', 'name' => 'Libur contoh']);
    $ends = app(AnnounceWinner::class)->execute($this->officer, $package)->tender()->sole()->objection_ends_at;
    expect($ends->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'))->toBe('2027-04-07 23:59:59');
});

it('langsung selesai bila masa sanggah nol hari', function () {
    $package = $this->market->tenderAnnounced(['objection_days' => 0]);
    expect($package->status)->toBe(SourcingStatus::Completed)->and($package->tender()->sole()->objection_ends_at)->toBeNull()
        ->and(fn () => ($this->object)($package, 0))->toThrow(BusinessRuleException::class);
});

it('menahan PO sampai tender selesai', function () {
    $package = $this->market->tenderAnnounced();
    $award = $package->awards()->sole();
    expect(fn () => app(SavePurchaseOrder::class)->execute($this->officer, $this->market->orderData($award), $award))->toThrow(BusinessRuleException::class)
        ->and(fn () => app(CompleteTender::class)->execute($this->officer, $package))->toThrow(BusinessRuleException::class, 'belum berakhir')
        ->and(app(CompleteDueTenders::class)->execute())->toBe(0);

    $this->travelTo($package->tender()->sole()->objection_ends_at->addMinute());
    $this->artisan('tenders:complete-due')->assertSuccessful();
    expect($package->refresh()->status)->toBe(SourcingStatus::Completed)->and($this->market->order($award->refresh())->award_id)->toBe($award->id);
});

it('menerima satu sanggahan dari peserta yang menawar dan bukan pemenang', function () {
    $package = $this->market->tenderAnnounced();
    Notification::fake();
    $objection = ($this->object)($package, 0, ['content' => 'Keberatan', 'file' => pdfUpload('bukti.pdf')]);
    Notification::assertSentTo($this->officer, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::TenderObjectionSubmitted);
    $file = $objection->files()->sole();

    expect($this->officer->can('download', $file))->toBeTrue()->and($this->market->vendors[0]->can('download', $file))->toBeTrue()
        ->and($this->market->vendors[1]->can('download', $file))->toBeFalse()->and($this->market->vendors[1]->can('view', $objection))->toBeFalse()
        ->and(fn () => ($this->object)($package, 0))->toThrow(BusinessRuleException::class, 'sudah mengajukan')
        ->and(fn () => ($this->object)($package, 1))->toThrow(BusinessRuleException::class, 'Pemenang tidak dapat')
        ->and(fn () => ($this->object)($package, 2, ['content' => '']))->toThrow(ValidationException::class)
        ->and(fn () => ($this->respond)($objection, false, $this->market->evaluator))->toThrow(AuthorizationException::class);

    // Sanggahan terbuka menahan penyelesaian, juga oleh jadwal.
    $this->travelTo($package->tender()->sole()->objection_ends_at->addMinute());
    expect(fn () => ($this->object)($package, 2))->toThrow(BusinessRuleException::class, 'sudah berakhir')
        ->and(app(CompleteDueTenders::class)->execute())->toBe(0)
        ->and(fn () => app(CompleteTender::class)->execute($this->officer, $package))->toThrow(BusinessRuleException::class, 'belum dijawab');
    ($this->respond)($objection, false);
    expect($objection->refresh()->status)->toBe(ObjectionStatus::Rejected)->and(fn () => ($this->respond)($objection, true))->toThrow(BusinessRuleException::class, 'sudah dijawab')
        ->and(app(CompleteDueTenders::class)->execute())->toBe(1);
});

it('menolak sanggahan dari peserta yang tidak menawar', function () {
    $this->market->vendors[] = $this->market->vendor();
    $package = $this->market->tenderAnnounced();
    expect(fn () => ($this->object)($package, 3))->toThrow(BusinessRuleException::class, 'mengirim penawaran');
});

it('mencabut pemenang dan mengulang penetapan setelah sanggahan diterima', function () {
    $package = $this->market->tenderAnnounced();
    ($this->respond)(($this->object)($package, 0), true);
    $first = $package->awards()->sole();
    expect($package->refresh()->status)->toBe(SourcingStatus::Evaluation)->and($first->status)->toBe(AwardStatus::Revoked)->and($package->vendorStatus())->toBe(SourcingStatus::Evaluation)
        ->and($package->tender()->sole()->announced_at)->toBeNull()
        ->and(fn () => app(SavePurchaseOrder::class)->execute($this->officer, $this->market->orderData($first), $first))->toThrow(BusinessRuleException::class)
        ->and(fn () => $this->market->propose($package, 1))->toThrow(ValidationException::class);

    $this->travel(1)->minutes();
    $this->market->approve($this->market->propose($package, 0, 'Pemenang pertama tidak memenuhi syarat.'));
    $package = app(AnnounceWinner::class)->execute($this->officer, $package->refresh());
    expect($package->awards()->where('status', AwardStatus::Approved)->sole()->vendor_id)->toBe($this->market->vendors[0]->vendor_id)
        ->and(($this->object)($package, 1)->status)->toBe(ObjectionStatus::Submitted);
});

it('menyatakan gagal lalu membuat tender ulang dengan ketentuan yang sama', function () {
    $package = $this->market->tenderScored([['50', '50'], ['50', '50'], ['50', '50']]);
    app(FailPackage::class)->execute($this->officer, $package, SourcingStatus::Failed, 'Tidak ada yang lulus teknis');
    $requisition = $package->requisitions()->sole();
    expect($requisition->status)->toBe(RequisitionStatus::Approved);

    $copy = app(ReissuePackage::class)->execute($this->officer, $package->refresh());
    expect($copy->isTender())->toBeTrue()->and($copy->parent_package_id)->toBe($package->id)->and($copy->isTwoEnvelope())->toBeTrue()->and($copy->status)->toBe(SourcingStatus::Draft)
        ->and($copy->members()->where('role', 'chair')->count())->toBe(1)->and($copy->participants()->count())->toBe(0)
        // Jadwal lama sudah lewat, jadi tidak ikut disalin.
        ->and($copy->schedules()->count())->toBe(0)
        ->and(fn () => app(PublishPackage::class)->execute($this->officer, $copy))->toThrow(BusinessRuleException::class, 'Isi batas pendaftaran');
});

it('mencatat jaminan penawaran hanya setelah pembukaan dan hanya untuk penawar', function () {
    $this->market->vendors[] = $this->market->vendor();
    $package = $this->market->tenderClosed();
    $data = ['type' => 'bid', 'vendor_id' => $this->market->vendors[0]->vendor_id, 'issuer' => 'Bank Contoh', 'number' => 'BG-001', 'amount' => '5000000', 'valid_until' => now()->addMonths(3)->toDateString()];
    $record = fn (array $overrides = [], $actor = null) => app(RecordGuarantee::class)->execute($actor ?? $this->officer, $package->refresh(), [...$data, ...$overrides]);

    expect($record)->toThrow(BusinessRuleException::class);
    $this->market->confirm($package);
    $guarantee = $record(['file' => pdfUpload('jaminan.pdf')]);
    expect($guarantee->status)->toBe(GuaranteeStatus::Active)->and($guarantee->vendor()?->id)->toBe($this->market->vendors[0]->vendor_id)
        ->and($this->officer->can('download', $guarantee->files()->sole()))->toBeTrue()->and($this->market->vendors[1]->can('download', $guarantee->files()->sole()))->toBeFalse()
        ->and($record)->toThrow(ValidationException::class)
        ->and(fn () => $record(['number' => 'BG-002', 'vendor_id' => $this->market->vendors[3]->vendor_id]))->toThrow(BusinessRuleException::class, 'penawarannya sudah dibuka')
        ->and(fn () => $record(['number' => 'BG-003', 'type' => 'performance']))->toThrow(BusinessRuleException::class)
        ->and(fn () => $record(['number' => 'BG-004', 'amount' => '0']))->toThrow(ValidationException::class)
        ->and(fn () => $record(['number' => 'BG-005'], $this->market->evaluator))->toThrow(AuthorizationException::class);

    $settle = fn (array $data) => app(SettleGuarantee::class)->execute($this->officer, $guarantee, $data);
    expect(fn () => $settle(['status' => 'claimed']))->toThrow(ValidationException::class)->and(fn () => $settle(['status' => 'active']))->toThrow(ValidationException::class)
        ->and($settle(['status' => 'returned'])->status)->toBe(GuaranteeStatus::Returned)
        ->and(fn () => $settle(['status' => 'claimed', 'note' => 'Mundur']))->toThrow(BusinessRuleException::class, 'sudah dikembalikan');
});

it('mencatat jaminan pelaksanaan hanya untuk pemenang', function () {
    $package = $this->market->tenderCompleted();
    $record = fn (int $vendor) => app(RecordGuarantee::class)->execute($this->officer, $package, [
        'type' => 'performance', 'vendor_id' => $this->market->vendors[$vendor]->vendor_id, 'issuer' => 'Bank Contoh', 'number' => "JP-{$vendor}", 'amount' => '11250000', 'valid_until' => now()->addYear()->toDateString(),
    ]);
    expect(fn () => $record(0))->toThrow(BusinessRuleException::class, 'hanya untuk pemenang')->and($record(1)->owner_type)->toBe('award');
});

it('menutup semua jalan ke tender saat modul dimatikan dan memulihkannya tanpa kehilangan data', function () {
    $package = $this->market->tenderAnnounced();
    $minutes = $package->openings()->firstOrFail()->minutes()->sole();
    $admin = superAdmin();
    app(SetModuleState::class)->execute($admin, Module::Tendering, false);

    expect($this->officer->can('view', $package))->toBeFalse()->and($this->officer->can('download', $minutes))->toBeFalse()->and($this->market->vendors[0]->can('view', $package))->toBeFalse()
        ->and(SourcingPackage::query()->scopes(['forVendor' => [$this->market->vendors[0]]])->count())->toBe(0);
    foreach ([
        fn () => ($this->object)($package, 0), fn () => app(CompleteTender::class)->execute($this->officer, $package), fn () => $this->market->tenderDraft(),
        fn () => app(FailPackage::class)->execute($this->officer, $package, SourcingStatus::Failed, 'Uji'),
    ] as $call) {
        try {
            $call();
            $this->fail('Seharusnya ditolak.');
        } catch (Throwable $exception) {
            expect($exception)->toBeInstanceOf($exception instanceof AuthorizationException ? AuthorizationException::class : ModuleDisabledException::class);
        }
    }

    // PR bernilai besar memakai RFQ selama modul mati (PRD 9.1).
    expect($this->market->draft(requisition: $this->market->largeRequisition())->isTender())->toBeFalse();

    app(SetModuleState::class)->execute($admin, Module::Tendering, true);
    expect($this->officer->can('view', $package))->toBeTrue()->and(($this->object)($package, 0)->status)->toBe(ObjectionStatus::Submitted);
});
