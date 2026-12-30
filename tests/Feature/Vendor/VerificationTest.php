<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Vendor\Actions\ActivateVendor;
use App\Domain\Vendor\Actions\CancelVendorBlacklist;
use App\Domain\Vendor\Actions\DeactivateVendor;
use App\Domain\Vendor\Actions\ProposeVendorBlacklist;
use App\Domain\Vendor\Actions\RequestVendorRevision;
use App\Domain\Vendor\Actions\ReviewVendorBankAccount;
use App\Domain\Vendor\Actions\ReviewVendorDocument;
use App\Domain\Vendor\Actions\SetVendorAvl;
use App\Domain\Vendor\Actions\SubmitVendorBankAccount;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Actions\SubmitVendorForVerification;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Admin\Resources\Vendors\Pages\ViewVendor;
use App\Filament\Admin\Resources\Vendors\RelationManagers\BlacklistsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\BankAccountsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\DocumentsRelationManager;
use App\Filament\Vendor\Resources\Company\Pages\ViewCompany;
use App\Support\Audit\AuditEntry;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(fn () => Storage::fake('private'));

function sentCode(object $notifiable, TemplateCode $code): void
{
    Notification::assertSentTo($notifiable, fn (TemplatedNotification $mail) => $mail->code === $code);
}

describe('pengajuan', function () {
    it('ditolak dengan daftar kekurangan yang jelas', function () {
        app(SaveCustomFieldDefinition::class)->execute(superAdmin(), ['entity' => 'vendor', 'key' => 'skala', 'label' => 'Skala usaha', 'type' => 'text', 'is_required' => true]);
        $owner = VendorUser::factory()->create(['vendor_id' => Vendor::factory()->create(['status' => VendorStatus::Registered])->id]);

        try {
            app(SubmitVendorForVerification::class)->execute($owner, $owner->vendor);
            $this->fail('Pengajuan seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            expect($exception->getMessage())->toContain('NPWP')->toContain('Bidang usaha')->toContain('Kontak')->toContain('Akta')->toContain('Rekening bank')->toContain('Skala usaha');
        }

        expect($owner->vendor->refresh()->status)->toBe(VendorStatus::Registered)
            ->and(AuditEntry::query()->where('event', 'vendor.submitted')->count())->toBe(0);
    });

    it('mengunci data dan memberi tahu pemeriksa serta Finance', function () {
        $owner = completeVendorOwner();
        $officer = internalUser(RoleName::ProcurementOfficer);
        $finance = internalUser(RoleName::Finance);
        $requester = internalUser(RoleName::Requester);
        Notification::fake();

        actingInVendor($owner);
        livewire(ViewCompany::class)->callAction('submit')->assertRedirect();

        expect($owner->vendor->refresh()->status)->toBe(VendorStatus::Verification);
        sentCode($officer, TemplateCode::VendorSubmitted);
        sentCode($finance, TemplateCode::VendorBankSubmitted);
        Notification::assertNothingSentTo($requester);
        expect(fn () => app(SubmitVendorForVerification::class)->execute($owner, $owner->vendor))->toThrow(BusinessRuleException::class);
    });
});

describe('dokumen', function () {
    it('diperiksa satu per satu dan ditolak dengan catatan', function () {
        $vendor = submittedVendor();
        $officer = actingInAdmin(internalUser(RoleName::ProcurementOfficer));
        [$first, $second] = $vendor->documents()->get()->all();
        $manager = fn () => livewire(DocumentsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => ViewVendor::class]);

        $manager()->callTableAction('approve', $first)->assertNotified('Dokumen diverifikasi');
        $manager()->callTableAction('reject', $second, ['note' => ''])->assertHasErrors();
        $manager()->callTableAction('reject', $second, ['note' => 'Nomor tidak sesuai'])->assertHasNoErrors();

        expect($first->refresh()->status)->toBe(ReviewStatus::Verified)->and($first->verified_by)->toBe($officer->id)
            ->and($second->refresh()->note)->toBe('Nomor tidak sesuai')
            ->and(fn () => app(ReviewVendorDocument::class)->execute($officer, $second, true))->toThrow(BusinessRuleException::class, 'sudah diperiksa')
            ->and(fn () => app(ReviewVendorDocument::class)->execute($officer, $vendor->documents()->latest('id')->firstOrFail(), false, ''))->toThrow(ValidationException::class);
    });

    it('tidak dapat diperiksa pengunggahnya, peran lain, atau sebelum diajukan', function () {
        $officer = internalUser(RoleName::ProcurementOfficer);
        $vendor = activeVendor();
        $document = app(SubmitVendorDocument::class)->execute($officer, $vendor, documentData(VendorDocumentType::query()->firstOrFail()));

        expect(fn () => app(ReviewVendorDocument::class)->execute($officer, $document, true))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ReviewVendorDocument::class)->execute(internalUser(RoleName::Finance), $document, true))->toThrow(AuthorizationException::class)
            ->and(app(ReviewVendorDocument::class)->execute(internalUser(RoleName::ProcurementOfficer), $document, true)->status)->toBe(ReviewStatus::Verified);

        $draft = completeVendorOwner()->vendor->documents()->firstOrFail();
        expect(fn () => app(ReviewVendorDocument::class)->execute($officer, $draft, true))->toThrow(BusinessRuleException::class);
    });

    it('lama tetap sah sampai penggantinya diverifikasi', function () {
        Notification::fake();
        $vendor = activeVendor();
        $owner = $vendor->users()->firstOrFail();
        $type = VendorDocumentType::query()->firstOrFail();
        $old = $vendor->documents()->where('type_id', $type->id)->sole();

        $first = app(SubmitVendorDocument::class)->execute($owner, $vendor, documentData($type, ['number' => 'BARU-1']));
        $second = app(SubmitVendorDocument::class)->execute($owner, $vendor, documentData($type, ['number' => 'BARU-2']));
        expect($old->refresh()->status)->toBe(ReviewStatus::Verified)->and($first->refresh()->status)->toBe(ReviewStatus::Replaced);

        app(ReviewVendorDocument::class)->execute(internalUser(RoleName::ProcurementOfficer), $second, true);
        expect($old->refresh()->status)->toBe(ReviewStatus::Replaced)->and($second->refresh()->status)->toBe(ReviewStatus::Verified);
        sentCode($owner, TemplateCode::VendorDocumentReviewed);
    });

    it('menolak tanggal dan berkas yang tidak sah', function (array $overrides) {
        $vendor = Vendor::factory()->create();
        $type = VendorDocumentType::query()->create(['code' => 'SIUJK', 'name' => 'SIUJK', 'has_expiry' => true]);
        expect(fn () => app(SubmitVendorDocument::class)->execute(internalUser(RoleName::ProcurementOfficer), $vendor, documentData($type, $overrides)))->toThrow(ValidationException::class);
        expect($vendor->documents()->count())->toBe(0)->and(Storage::disk('private')->allFiles())->toBe([]);
    })->with([
        'tanpa tanggal berakhir' => [['expires_at' => null]],
        'sudah kedaluwarsa' => [fn () => ['expires_at' => now('Asia/Jakarta')->subDay()->toDateString()]],
        'terbit di masa depan' => [fn () => ['issued_at' => now('Asia/Jakarta')->addDay()->toDateString()]],
        'tanpa berkas' => [['file' => null]],
        'berkas palsu' => [fn () => ['file' => UploadedFile::fake()->createWithContent('a.pdf', '<?php')]],
    ]);

    it('dijaga database agar hanya satu yang sah per jenis', function () {
        $document = activeVendor()->documents()->firstOrFail();
        $copy = collect($document->getAttributes())->except(['id', 'open_key'])->all();
        expect(fn () => DB::table('vendor_documents')->insert($copy))->toThrow(UniqueConstraintViolationException::class);
    });
});

describe('perbaikan dan pengaktifan', function () {
    it('mengembalikan pendaftaran ke vendor lalu dapat diajukan ulang', function () {
        $vendor = submittedVendor();
        $owner = $vendor->users()->firstOrFail();
        Notification::fake();
        actingInAdmin(internalUser(RoleName::ProcurementOfficer));

        livewire(ViewVendor::class, ['record' => $vendor->id])->callAction('requestRevision', ['note' => ''])->assertHasErrors();
        livewire(ViewVendor::class, ['record' => $vendor->id])->callAction('requestRevision', ['note' => 'Perbarui akta'])->assertHasNoErrors();
        expect($vendor->refresh()->status)->toBe(VendorStatus::Revision);
        sentCode($owner, TemplateCode::VendorRevisionRequested);

        $this->app['auth']->forgetGuards();
        actingInVendor($owner);
        $this->get('/vendor/company')->assertSee('Perbarui akta');
        expect(app(SubmitVendorForVerification::class)->execute($owner, $vendor)->revision_note)->toBeNull();
    });

    it('hanya setelah semua dokumen wajib dan rekening diverifikasi', function () {
        $vendor = submittedVendor();
        $officer = internalUser(RoleName::ProcurementOfficer);
        $activate = fn () => app(ActivateVendor::class)->execute($officer, $vendor);

        expect($activate)->toThrow(BusinessRuleException::class, 'belum terverifikasi');
        $vendor->documents()->get()->each(fn ($document) => app(ReviewVendorDocument::class)->execute($officer, $document, true));
        expect($activate)->toThrow(BusinessRuleException::class, 'Rekening bank belum diverifikasi');
        expect($vendor->refresh()->status)->toBe(VendorStatus::Verification);

        app(ReviewVendorBankAccount::class)->execute(internalUser(RoleName::Finance), $vendor->bankAccounts()->sole(), true);
        expect($activate()->status)->toBe(VendorStatus::Active)->and($activate)->toThrow(BusinessRuleException::class);
    });

    it('tidak dapat dilakukan petugas yang mengajukan atau peran tanpa izin', function () {
        $officer = internalUser(RoleName::ProcurementOfficer);
        $vendor = completeVendorOwner()->vendor;
        app(SubmitVendorForVerification::class)->execute($officer, $vendor);

        expect(fn () => app(ActivateVendor::class)->execute($officer, $vendor))->toThrow(BusinessRuleException::class, 'petugas lain')
            ->and(fn () => app(ActivateVendor::class)->execute(superAdmin(), $vendor))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ActivateVendor::class)->execute(internalUser(RoleName::Finance), $vendor))->toThrow(AuthorizationException::class);
    });

    it('menampilkan aksi sesuai peran', function () {
        $vendor = submittedVendor();
        actingInAdmin(internalUser(RoleName::Auditor));
        livewire(ViewVendor::class, ['record' => $vendor->id])->assertOk()->assertSee('Linimasa')
            ->assertActionHidden('activate')->assertActionHidden('requestRevision')->assertActionHidden('edit')->assertActionHidden('proposeBlacklist');
        actingInAdmin(internalUser(RoleName::ProcurementManager));
        livewire(ViewVendor::class, ['record' => $vendor->id])->assertActionVisible('activate')->assertActionVisible('requestRevision')->assertActionHidden('deactivate');
    });
});

describe('rekening bank', function () {
    it('baru hanya menggantikan yang lama setelah diverifikasi Finance', function () {
        $vendor = activeVendor();
        $owner = $vendor->users()->firstOrFail();
        $old = $vendor->bankAccounts()->sole();
        $finance = internalUser(RoleName::Finance);
        Notification::fake();

        $new = app(SubmitVendorBankAccount::class)->execute($owner, $vendor, bankData(['account_number' => '9876-543-210']));
        expect($old->refresh()->status)->toBe(ReviewStatus::Verified)->and($new->account_number)->toBe('9876543210');
        sentCode($finance, TemplateCode::VendorBankSubmitted);
        sentCode($owner, TemplateCode::VendorBankChangeRequested);

        actingInAdmin($finance);
        livewire(BankAccountsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => ViewVendor::class])
            ->assertSee('9876543210')->callTableAction('approve', $new)->assertNotified('Rekening diverifikasi');
        expect($old->refresh()->status)->toBe(ReviewStatus::Replaced)->and($new->refresh()->status)->toBe(ReviewStatus::Verified)
            ->and($vendor->refresh()->status)->toBe(VendorStatus::Active);
    });

    it('yang ditolak tidak mengubah rekening lama', function () {
        $vendor = activeVendor();
        $old = $vendor->bankAccounts()->sole();
        $new = app(SubmitVendorBankAccount::class)->execute($vendor->users()->firstOrFail(), $vendor, bankData());

        app(ReviewVendorBankAccount::class)->execute(internalUser(RoleName::Finance), $new, false, 'Nama pemilik berbeda');
        expect($old->refresh()->status)->toBe(ReviewStatus::Verified)->and($new->refresh()->status)->toBe(ReviewStatus::Rejected);
    });

    it('hanya dapat diverifikasi Finance dan bukan pengajunya', function () {
        $vendor = activeVendor();
        $both = internalUser(RoleName::Finance, RoleName::ProcurementOfficer);
        $account = app(SubmitVendorBankAccount::class)->execute($both, $vendor, bankData());

        foreach ([$both, internalUser(RoleName::ProcurementManager), superAdmin()] as $actor) {
            expect(fn () => app(ReviewVendorBankAccount::class)->execute($actor, $account, true))->toThrow(AuthorizationException::class);
        }
    });

    it('disimpan terenkripsi, disamarkan, dan tidak masuk audit', function () {
        $vendor = activeVendor();
        $account = $vendor->bankAccounts()->sole();

        expect(DB::table('vendor_bank_accounts')->value('account_number'))->not->toContain('1234567890')
            ->and($account->toArray())->not->toHaveKey('account_number')
            ->and(AuditEntry::query()->get()->toJson())->not->toContain('1234567890');

        actingInAdmin(internalUser(RoleName::ProcurementOfficer));
        livewire(BankAccountsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => ViewVendor::class])
            ->assertSee('7890')->assertDontSee('1234567890')->assertTableActionHidden('download', $account)->assertTableActionHidden('approve', $account);
        $this->get($account->file->url())->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->actingAs(internalUser(RoleName::Finance), 'web')->get($account->file->url())->assertOk();
    });

    it('menolak nomor yang tidak sah', function () {
        app(SubmitVendorBankAccount::class)->execute(internalUser(RoleName::ProcurementOfficer), Vendor::factory()->create(), bankData(['account_number' => '12AB']));
    })->throws(ValidationException::class);
});

describe('AVL, nonaktif, dan usulan blacklist', function () {
    // Usulan blacklist membutuhkan Procurement Manager lain sebagai penyetuju.
    beforeEach(fn () => internalUser(RoleName::ProcurementManager));

    it('mengatur AVL hanya untuk vendor layak dan melepasnya saat nonaktif', function () {
        $officer = internalUser(RoleName::ProcurementOfficer);
        $vendor = activeVendor();
        expect(fn () => app(SetVendorAvl::class)->execute($officer, submittedVendor(), true))->toThrow(BusinessRuleException::class);
        expect(app(SetVendorAvl::class)->execute($officer, $vendor, true)->is_avl)->toBeTrue();

        Notification::fake();
        $vendor = app(DeactivateVendor::class)->execute($officer, $vendor, 'Tidak merespons');
        expect($vendor->status)->toBe(VendorStatus::Inactive)->and($vendor->is_avl)->toBeFalse();
        sentCode($vendor->users()->firstOrFail(), TemplateCode::VendorDeactivated);

        expect(app(ActivateVendor::class)->execute($officer, $vendor)->status)->toBe(VendorStatus::Active);
    });

    it('menolak penonaktifan tanpa alasan, tanpa izin, atau dari status lain', function () {
        $vendor = activeVendor();
        expect(fn () => app(DeactivateVendor::class)->execute(internalUser(RoleName::ProcurementOfficer), $vendor, ''))->toThrow(ValidationException::class)
            ->and(fn () => app(DeactivateVendor::class)->execute(internalUser(RoleName::Auditor), $vendor, 'x'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DeactivateVendor::class)->execute(internalUser(RoleName::ProcurementOfficer), submittedVendor(), 'x'))->toThrow(BusinessRuleException::class);
    });

    it('mencatat usulan blacklist tanpa mengubah status dan tanpa terlihat vendor', function () {
        $vendor = activeVendor();
        actingInAdmin(internalUser(RoleName::ProcurementOfficer));
        livewire(ViewVendor::class, ['record' => $vendor->id])
            ->callAction('proposeBlacklist', ['reason' => 'Dokumen palsu', 'starts_at' => now('Asia/Jakarta')->toDateString()])->assertHasNoErrors();

        $proposal = $vendor->blacklists()->sole();
        expect($proposal->status)->toBe(BlacklistStatus::Proposed)->and($vendor->refresh()->status)->toBe(VendorStatus::Active)
            ->and(fn () => app(ProposeVendorBlacklist::class)->execute(internalUser(RoleName::ProcurementManager), $vendor, ['reason' => 'x', 'starts_at' => now('Asia/Jakarta')->toDateString()]))
            ->toThrow(BusinessRuleException::class, 'belum diputuskan');

        $owner = $vendor->users()->firstOrFail();
        expect($owner->can('view', $proposal))->toBeFalse()->and($owner->can('viewAny', $proposal::class))->toBeFalse();
        $this->app['auth']->forgetGuards();
        actingInVendor($owner);
        $this->get('/vendor/company')->assertOk()->assertDontSee('lacklist')->assertDontSee('Dokumen palsu');
    });

    it('membatalkan usulan sekali saja', function () {
        $vendor = activeVendor();
        $officer = actingInAdmin(internalUser(RoleName::ProcurementOfficer));
        $proposal = app(ProposeVendorBlacklist::class)->execute($officer, $vendor, ['reason' => 'x', 'starts_at' => now('Asia/Jakarta')->toDateString()]);

        livewire(BlacklistsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => ViewVendor::class])->callTableAction('cancel', $proposal)->assertNotified('Usulan dibatalkan');
        expect($proposal->refresh()->status)->toBe(BlacklistStatus::Cancelled)
            ->and(fn () => app(CancelVendorBlacklist::class)->execute($officer, $proposal))->toThrow(BusinessRuleException::class);
    });

    it('menolak usulan dari peran tanpa izin atau periode terbalik', function () {
        $vendor = activeVendor();
        $today = now('Asia/Jakarta')->toDateString();
        expect(fn () => app(ProposeVendorBlacklist::class)->execute(internalUser(RoleName::Finance), $vendor, ['reason' => 'x', 'starts_at' => $today]))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ProposeVendorBlacklist::class)->execute(internalUser(RoleName::ProcurementOfficer), $vendor, ['reason' => 'x', 'starts_at' => $today, 'ends_at' => '2020-01-01']))->toThrow(ValidationException::class);
    });
});

it('menolak persetujuan revisi dari peran tanpa izin', function () {
    app(RequestVendorRevision::class)->execute(internalUser(RoleName::Finance), submittedVendor(), 'x');
})->throws(AuthorizationException::class);

it('memperbarui kotak status di halaman detail setelah rekening diverifikasi', function () {
    $vendor = submittedVendor();
    actingInAdmin(internalUser(RoleName::Finance));
    $page = livewire(ViewVendor::class, ['record' => $vendor->id])->assertSee('Rekening bank belum diverifikasi Finance');

    livewire(BankAccountsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => ViewVendor::class])
        ->callTableAction('approve', $vendor->bankAccounts()->firstOrFail()->id)->assertDispatched('vendor-changed');

    $page->dispatch('vendor-changed')->assertDontSee('Rekening bank belum diverifikasi Finance');
});
