<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Sourcing\Actions\AnswerQuestion;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\ExtendDeadline;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Actions\PublishAddendum;
use App\Domain\Tendering\Actions\RecordAanwijzing;
use App\Domain\Tendering\Actions\RegisterParticipant;
use App\Domain\Tendering\Actions\SaveTender;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
});

it('membuat draft tender dari PR bernilai besar beserta jadwalnya', function () {
    $requisition = $this->market->largeRequisition();
    $package = $this->market->tenderDraft(requisition: $requisition)->refresh();

    expect($package->type)->toBe(SourcingType::Tender)->and($package->number)->toContain('TDR')
        ->and($package->isTwoEnvelope())->toBeTrue()->and($package->schedules()->count())->toBe(4)
        ->and($package->tender()->sole()->objection_days)->toBe(3)->and($package->members()->where('role', 'chair')->sole()->user_id)->toBe($this->market->evaluator->id)
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::InSourcing);

    // Mengosongkan aanwijzing menghapus jadwalnya, bukan menyimpan sisa lama.
    app(SaveTender::class)->execute($this->market->office->officer, [
        ...$this->market->tenderData(['aanwijzing_at' => null, 'aanwijzing_place' => null, 'pr_item_ids' => $requisition->items()->pluck('id')->all()], $requisition), 'lock_version' => $package->lock_version,
    ], $package);
    expect($package->scheduledAt(ScheduleStage::Aanwijzing))->toBeNull();
});

it('menolak PR bernilai kecil pada tender dan PR bernilai besar pada RFQ', function () {
    expect(fn () => $this->market->tenderDraft(requisition: $this->market->requisition()))->toThrow(BusinessRuleException::class, 'memakai metode')
        ->and(fn () => $this->market->draft(requisition: $this->market->largeRequisition()))->toThrow(BusinessRuleException::class, 'memakai metode');
});

it('menolak peran tanpa wewenang membuat tender', function (RoleName $role) {
    app(SaveTender::class)->execute(internalUser($role), $this->market->tenderData());
})->with([RoleName::Requester, RoleName::TenderCommittee, RoleName::Finance, RoleName::Auditor, RoleName::SuperAdmin])->throws(AuthorizationException::class);

it('menahan publikasi sampai syarat tender lengkap', function (Closure $overrides, string $message) {
    $draft = $this->market->tenderDraft($overrides($this->market));
    app(PublishPackage::class)->execute($this->market->office->officer, $draft);
})->with([
    'tanpa batas pendaftaran' => [fn () => ['registration_deadline' => null], 'Isi batas pendaftaran'],
    'pendaftaran setelah batas penawaran' => [fn () => ['registration_deadline' => now()->addDays(8)->toIso8601String()], 'Batas pendaftaran tidak boleh setelah'],
    'tanpa jadwal pembukaan' => [fn () => ['opening_at' => null], 'Isi waktu pembukaan'],
    'pembukaan sebelum batas penawaran' => [fn () => ['opening_at' => now()->addDays(5)->toIso8601String()], 'tidak boleh sebelum batas penawaran'],
    'aanwijzing setelah batas penawaran' => [fn () => ['aanwijzing_at' => now()->addDays(9)->toIso8601String()], 'Aanwijzing harus sebelum'],
    'pengumuman sebelum pembukaan' => [fn () => ['announcement_at' => now()->addDays(3)->toIso8601String()], 'Rencana pengumuman'],
    'panitia satu orang' => [fn (Market $market) => ['evaluator_ids' => [$market->evaluator->id]], 'minimal 2 anggota panitia'],
    'tanpa ketua' => [fn () => ['chair_id' => null], 'Pilih ketua panitia'],
    'dua sampul tanpa kriteria teknis' => [fn () => ['technical_criteria' => [], 'evaluation_method' => 'lowest_price'], 'memerlukan kriteria teknis'],
    'terbatas dengan undangan kurang' => [fn (Market $market) => ['access' => 'limited', 'vendor_ids' => [$market->vendors[0]->vendor_id]], 'Undang minimal 3 vendor'],
])->throws(BusinessRuleException::class);

it('mengabarkan tender terbuka hanya kepada vendor layak di bidang usahanya', function () {
    $other = $this->market->vendor(Category::factory()->create());
    Notification::fake();
    $package = $this->market->tender(registers: false);
    $isPublished = fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::TenderPublished;

    foreach ($this->market->vendors as $account) {
        Notification::assertSentTo($account, TemplatedNotification::class, $isPublished);
    }
    Notification::assertNotSentTo($other, TemplatedNotification::class);

    $visible = fn (VendorUser $account): bool => SourcingPackage::query()->scopes(['forVendor' => [$account]])->whereKey($package->id)->exists();
    expect($visible($this->market->vendors[0]))->toBeTrue()->and($visible($other))->toBeFalse()->and($other->can('register', $package))->toBeFalse()
        ->and(fn () => app(RegisterParticipant::class)->execute($other, $package))->toThrow(AuthorizationException::class);

    $this->market->vendors[0]->vendor->forceFill(['status' => VendorStatus::Blacklisted])->save();
    expect($visible($this->market->vendors[0]))->toBeFalse();
});

it('mendaftarkan vendor sekali dan baru setelah itu menerima penawaran', function () {
    $package = $this->market->tender(registers: false);
    expect(fn () => $this->market->bid($package, 0, ['5000000']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AskQuestion::class)->execute($this->market->vendors[0], $package, 'Halo'))->toThrow(AuthorizationException::class);

    $participant = app(RegisterParticipant::class)->execute($this->market->vendors[0], $package);
    expect($participant->status)->toBe(ParticipantStatus::Registered)
        ->and($this->market->bid($package, 0, ['5000000'])->version)->toBe(1)
        ->and(fn () => app(RegisterParticipant::class)->execute($this->market->vendors[0], $package))->toThrow(BusinessRuleException::class, 'sudah terdaftar');

    $this->travelTo($package->scheduledAt(ScheduleStage::Registration));
    expect(fn () => app(RegisterParticipant::class)->execute($this->market->vendors[1], $package))->toThrow(BusinessRuleException::class, 'pendaftaran sudah lewat');
});

it('membatasi tender terbatas pada vendor yang diundang', function () {
    $package = $this->market->tender(['access' => 'limited', 'vendor_ids' => array_map(fn (VendorUser $account): int => $account->vendor_id, $this->market->vendors)], registers: false);
    $outsider = $this->market->vendor();

    expect($outsider->can('view', $package))->toBeFalse()->and(fn () => app(RegisterParticipant::class)->execute($outsider, $package))->toThrow(AuthorizationException::class)
        ->and($package->participants()->pluck('status')->unique()->all())->toBe([ParticipantStatus::Invited])
        // Undangan saja belum cukup untuk menawar.
        ->and(fn () => $this->market->bid($package, 0, ['5000000']))->toThrow(AuthorizationException::class);
    app(RegisterParticipant::class)->execute($this->market->vendors[0], $package);
    expect($this->market->bid($package, 0, ['5000000'])->version)->toBe(1);
});

it('menerbitkan berita acara aanwijzing sekali tanpa membuka identitas peserta', function () {
    $package = $this->market->tender();
    $data = ['held_at' => $package->scheduledAt(ScheduleStage::Aanwijzing)->addHour()->toIso8601String(), 'place' => 'Ruang rapat', 'summary' => 'Penjelasan ruang lingkup', 'participant_ids' => [$this->market->participant($package, 0)->id]];
    $record = fn (?User $actor = null, array $overrides = []) => app(RecordAanwijzing::class)->execute($actor ?? $this->market->evaluator, $package, [...$data, ...$overrides]);

    expect(fn () => $record(overrides: ['held_at' => now()->toIso8601String()]))->toThrow(BusinessRuleException::class, 'dijadwalkan pada');
    $question = app(AskQuestion::class)->execute($this->market->vendors[0], $package, 'Pertanyaan asli PT saya');
    app(AnswerQuestion::class)->execute($this->market->evaluator, $question, ['published_question' => 'Apakah boleh merek setara?', 'answer' => 'Boleh']);

    $this->travelTo($package->scheduledAt(ScheduleStage::Aanwijzing)->addHours(2));
    expect(fn () => $record(internalUser(RoleName::TenderCommittee)))->toThrow(AuthorizationException::class)
        ->and(fn () => $record(overrides: ['participant_ids' => [999999]]))->toThrow(BusinessRuleException::class, 'sudah terdaftar')
        ->and(fn () => $record(overrides: ['summary' => '']))->toThrow(ValidationException::class);
    Notification::fake();
    $minutes = $record()->minutes()->sole();
    foreach ($this->market->vendors as $account) {
        Notification::assertSentTo($account, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::TenderAanwijzing);
        expect($account->can('download', $minutes))->toBeTrue();
    }

    expect(Storage::disk('private')->get($minutes->path))->toStartWith('%PDF')->and($this->market->vendor(Category::factory()->create())->can('download', $minutes))->toBeFalse()
        ->and(fn () => $record())->toThrow(BusinessRuleException::class, 'sudah diterbitkan');
});

it('menerbitkan addendum bernomor dan memundurkan batas serta jadwal pembukaan', function () {
    $package = $this->market->tender();
    $officer = $this->market->office->officer;
    $publish = fn (array $overrides = [], $actor = null) => app(PublishAddendum::class)->execute($actor ?? $officer, $package->refresh(), ['title' => 'Perubahan garansi', 'content' => 'Garansi menjadi tiga tahun.', ...$overrides]);

    expect(fn () => $publish(actor: $this->market->evaluator))->toThrow(AuthorizationException::class)->and(fn () => $publish(['title' => '']))->toThrow(ValidationException::class);
    Notification::fake();
    $first = $publish(['files' => [pdfUpload('garansi.pdf')]]);
    $deadline = now()->addDays(10)->startOfSecond();
    $second = $publish(['deadline' => $deadline->toIso8601String()]);

    expect([$first->number, $second->number])->toBe([1, 2])->and($this->market->vendors[1]->can('download', $first->files()->sole()))->toBeTrue()
        ->and($package->refresh()->submission_deadline->equalTo($deadline))->toBeTrue()->and($package->scheduledAt(ScheduleStage::Opening)->equalTo($deadline))->toBeTrue();
    Notification::assertSentTo($this->market->vendors[0], TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::TenderAddendum && $sent->data['addendum'] === '2');

    $this->travelTo($deadline);
    expect(fn () => $publish())->toThrow(BusinessRuleException::class, 'sebelum batas penawaran');
});

it('dapat memperpanjang pendaftaran bersama batas penawaran', function () {
    $package = $this->market->tender(registers: false);
    $this->travelTo($package->scheduledAt(ScheduleStage::Registration)->addHour());
    app(ExtendDeadline::class)->execute($this->market->office->officer, $package, ['deadline' => now()->addDays(9)->toIso8601String(), 'registration_deadline' => now()->addDays(5)->toIso8601String(), 'reason' => 'Peserta kurang']);
    expect(app(RegisterParticipant::class)->execute($this->market->vendors[0], $package->refresh())->status)->toBe(ParticipantStatus::Registered)
        ->and($package->refresh()->status)->toBe(SourcingStatus::Published);
});
