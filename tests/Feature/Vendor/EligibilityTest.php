<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Vendor\Actions\DeactivateVendor;
use App\Domain\Vendor\Actions\ReviewVendorDocument;
use App\Domain\Vendor\Actions\SaveVendorDocumentType;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use App\Domain\Vendor\VendorEligibility;
use App\Filament\Admin\Resources\Vendors\Pages\ListVendors;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo('2027-03-01 03:00:00'); // 10.00 WIB
    $this->permit = VendorDocumentType::query()->create(['code' => 'IZIN', 'name' => 'Izin usaha', 'is_required' => true, 'has_expiry' => true]);
});

/** Layanan dan query daftar harus selalu sepakat. */
function eligible(Vendor $vendor): bool
{
    $service = app(VendorEligibility::class);
    $byService = $service->isEligible($vendor);
    expect($service->apply(Vendor::query())->whereKey($vendor->id)->exists())->toBe($byService);

    return $byService;
}

/** Perpanjangan izin yang langsung diverifikasi, dengan tanggal berakhir tertentu. */
function renewPermit(Vendor $vendor, VendorDocumentType $type, string $expires): void
{
    $document = app(SubmitVendorDocument::class)->execute($vendor->users()->firstOrFail(), $vendor, documentData($type, ['expires_at' => $expires]));
    app(ReviewVendorDocument::class)->execute(internalUser(RoleName::ProcurementOfficer), $document, true);
}

describe('kelayakan', function () {
    it('mengikuti status vendor', function (VendorStatus $status) {
        $vendor = activeVendor();
        expect(eligible($vendor))->toBeTrue();

        $vendor->forceFill(['status' => $status])->save();
        expect(eligible($vendor))->toBeFalse()
            ->and(fn () => app(VendorEligibility::class)->ensureEligible($vendor))->toThrow(BusinessRuleException::class, $status->label());
    })->with(array_values(array_filter(VendorStatus::cases(), fn (VendorStatus $status) => $status !== VendorStatus::Active)));

    it('gugur sehari setelah dokumen wajib berakhir menurut waktu setempat', function () {
        $vendor = activeVendor();
        renewPermit($vendor, $this->permit, '2027-03-10');

        $this->travelTo('2027-03-10 16:59:00'); // 23.59 WIB
        expect(eligible($vendor))->toBeTrue();
        $this->travelTo('2027-03-10 17:01:00'); // 00.01 WIB tanggal 11
        expect(eligible($vendor))->toBeFalse()->and(app(VendorEligibility::class)->reasons($vendor))->toBe(['Dokumen wajib Izin usaha sudah kedaluwarsa.']);
    });

    it('mengabaikan dokumen tidak wajib tetapi menerapkan jenis wajib baru', function () {
        $vendor = activeVendor();
        $data = ['code' => 'ISO', 'name' => 'ISO', 'is_required' => false, 'has_expiry' => false, 'is_active' => true];
        $type = app(SaveVendorDocumentType::class)->execute(superAdmin(), $data);
        expect(eligible($vendor))->toBeTrue();

        app(SaveVendorDocumentType::class)->execute(superAdmin(), [...$data, 'is_required' => true], $type);
        expect(eligible($vendor))->toBeFalse();
        app(SaveVendorDocumentType::class)->execute(superAdmin(), [...$data, 'is_required' => true, 'is_active' => false], $type);
        expect(eligible($vendor))->toBeTrue();
    });

    it('membaca status terbaru walau model di memori sudah usang', function () {
        $vendor = activeVendor();
        $stale = Vendor::query()->findOrFail($vendor->id);
        app(DeactivateVendor::class)->execute(internalUser(RoleName::ProcurementOfficer), $vendor, 'x');
        expect(app(VendorEligibility::class)->isEligible($stale))->toBeFalse();
    });

    it('dapat disaring di daftar vendor tanpa query berulang', function () {
        $eligible = activeVendor();
        $other = submittedVendor();
        actingInAdmin(internalUser(RoleName::ProcurementOfficer));

        livewire(ListVendors::class)->assertCanSeeTableRecords([$eligible, $other])
            ->filterTable('eligible', true)->assertCanSeeTableRecords([$eligible])->assertCanNotSeeTableRecords([$other]);
    });

    it('menghitung dokumen yang perlu diperiksa hanya bila vendor sudah mengajukan', function () {
        $submitted = submittedVendor();
        $draft = completeVendorOwner()->vendor;
        actingInAdmin(internalUser(RoleName::ProcurementOfficer));

        livewire(ListVendors::class)
            ->assertTableColumnStateSet('pending_documents_count', $submitted->documents()->count(), $submitted)
            ->assertTableColumnStateSet('pending_documents_count', 0, $draft);
    });
});

describe('pengingat dokumen', function () {
    beforeEach(function () {
        $this->vendor = activeVendor();
        renewPermit($this->vendor, $this->permit, '2027-06-01');
        $this->owner = $this->vendor->users()->firstOrFail();
        Notification::fake();
        $this->remind = function (string $date): int {
            $this->travelTo($date.' 03:00:00');
            $this->artisan('vendors:remind-documents')->assertSuccessful();

            return Notification::sent($this->owner, TemplatedNotification::class, fn ($mail) => $mail->code === TemplateCode::VendorDocumentExpiring)->count();
        };
    });

    it('dikirim sekali pada 60, 30, dan 7 hari', function () {
        expect(($this->remind)('2027-04-01'))->toBe(0)
            ->and(($this->remind)('2027-04-02'))->toBe(1)
            ->and(($this->remind)('2027-04-02'))->toBe(1)
            ->and(($this->remind)('2027-04-20'))->toBe(1)
            ->and(($this->remind)('2027-05-02'))->toBe(2)
            ->and(($this->remind)('2027-05-25'))->toBe(3)
            ->and(($this->remind)('2027-06-01'))->toBe(3)
            ->and(($this->remind)('2027-06-02'))->toBe(3);
    });

    it('tetap menyusul bila jadwal sempat mati', function () {
        expect(($this->remind)('2027-05-10'))->toBe(1)->and(DB::table('vendor_reminders')->pluck('days_before')->all())->toBe([30]);
    });

    it('mengikuti pengaturan', function () {
        app(UpdateSettings::class)->execute(superAdmin(), ['vendor.document_reminder_days' => '14,90']);
        expect(($this->remind)('2027-03-03'))->toBe(1)->and(DB::table('vendor_reminders')->pluck('days_before')->all())->toBe([90]);
    });

    it('tidak dikirim ke vendor nonaktif, akun staf, atau vendor lain', function () {
        $staff = VendorUser::factory()->create(['vendor_id' => $this->vendor->id, 'role' => VendorUserRole::Staff]);
        $stranger = VendorUser::factory()->create();
        ($this->remind)('2027-04-02');
        Notification::assertNothingSentTo([$staff, $stranger]);

        app(DeactivateVendor::class)->execute(internalUser(RoleName::ProcurementOfficer), $this->vendor, 'x');
        expect(($this->remind)('2027-05-02'))->toBe(1);
    });

    it('memakai dokumen pengganti setelah diperpanjang', function () {
        renewPermit($this->vendor, $this->permit, '2028-06-01');
        expect(($this->remind)('2027-05-25'))->toBe(0);
    });

    it('terdaftar di jadwal harian', function () {
        $this->artisan('schedule:list')->expectsOutputToContain('vendors:remind-documents')->assertSuccessful();
    });
});
