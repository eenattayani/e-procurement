<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Actions\DeleteVendorContact;
use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Actions\SaveVendorContact;
use App\Domain\Vendor\Actions\SaveVendorUser;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Admin\Resources\Vendors\Pages\CreateVendor;
use App\Filament\Admin\Resources\Vendors\Pages\EditVendor;
use App\Filament\Shared\Vendors\RelationManagers\AccountsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\ContactsRelationManager;
use App\Filament\Vendor\Resources\Company\Pages\EditCompany;
use App\Filament\Vendor\Resources\Company\Pages\ViewCompany;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(fn () => Storage::fake('private'));

describe('profil', function () {
    it('dibuat petugas lewat layar dengan bidang usaha dan field tambahan', function () {
        app(SaveCustomFieldDefinition::class)->execute(superAdmin(), ['entity' => 'vendor', 'key' => 'skala', 'label' => 'Skala', 'type' => 'select', 'options' => ['Kecil', 'Besar'], 'is_required' => true]);
        actingInAdmin(internalUser(RoleName::ProcurementOfficer));
        $data = vendorProfile(['npwp' => '01.234.567.8-901.000']);

        livewire(CreateVendor::class)->fillForm($data)->call('create')->assertHasFormErrors(['custom_fields.skala']);
        livewire(CreateVendor::class)->fillForm([...$data, 'custom_fields' => ['skala' => 'Kecil']])->call('create')->assertHasNoFormErrors();

        $vendor = Vendor::query()->sole();
        expect($vendor->npwp)->toBe('012345678901000')->and($vendor->status)->toBe(VendorStatus::Registered)
            ->and($vendor->categories()->count())->toBe(1)->and($vendor->customFields())->toBe(['skala' => 'Kecil']);

        livewire(EditVendor::class, ['record' => $vendor->id])->assertFormSet(['custom_fields.skala' => 'Kecil'])
            ->fillForm(['city' => 'Jakarta'])->call('save')->assertHasNoFormErrors();
        expect($vendor->refresh()->city)->toBe('Jakarta')->and($vendor->categories()->count())->toBe(1);
    });

    it('menolak NPWP atau NIB yang salah atau sudah dipakai', function (array $data) {
        $existing = app(SaveVendor::class)->execute(internalUser(RoleName::ProcurementOfficer), vendorProfile(['npwp' => '1234567890123456', 'nib' => '1234567890123']));
        expect($existing->exists)->toBeTrue()
            ->and(fn () => app(SaveVendor::class)->execute(internalUser(RoleName::ProcurementOfficer), vendorProfile($data)))->toThrow(ValidationException::class);
    })->with([[['npwp' => '123']], [['nib' => '12345']], [['npwp' => '1234 5678 9012 3456']], [['nib' => '1234567890123']], [['website' => 'javascript:alert(1)']]]);

    it('diubah vendor lewat portal tanpa mengirim ID', function () {
        $owner = completeVendorOwner();
        actingInVendor($owner);
        livewire(EditCompany::class)->fillForm(['city' => 'Surabaya', 'npwp' => '9999888877776666'])->call('save')->assertHasNoFormErrors();
        expect($owner->vendor->refresh()->only(['city', 'npwp']))->toBe(['city' => 'Surabaya', 'npwp' => '9999888877776666']);
    });

    it('mengunci identitas hukum bagi vendor yang sudah diverifikasi', function (array $change) {
        $vendor = activeVendor();
        $owner = $vendor->users()->firstOrFail();

        expect(fn () => app(SaveVendor::class)->execute($owner, $change, $vendor))->toThrow(BusinessRuleException::class, 'sudah diverifikasi');
        expect(app(SaveVendor::class)->execute($owner, ['city' => 'Medan'], $vendor)->city)->toBe('Medan');
        expect(app(SaveVendor::class)->execute(internalUser(RoleName::ProcurementOfficer), ['name' => 'PT Ganti Nama'], $vendor)->name)->toBe('PT Ganti Nama');
    })->with([
        'nama' => fn () => ['name' => 'PT Lain'],
        'NPWP' => fn () => ['npwp' => '1111222233334444'],
        'bidang usaha' => fn () => ['categories' => [Category::factory()->create()->id]],
    ]);

    it('terkunci bagi vendor selama diperiksa', function () {
        $vendor = submittedVendor();
        $owner = $vendor->users()->firstOrFail();
        $type = VendorDocumentType::query()->firstOrFail();

        expect(fn () => app(SaveVendor::class)->execute($owner, ['city' => 'Medan'], $vendor))->toThrow(BusinessRuleException::class)
            ->and(fn () => app(SaveVendorContact::class)->execute($owner, $vendor, ['name' => 'X', 'phone' => '0811222333']))->toThrow(BusinessRuleException::class)
            ->and(fn () => app(SubmitVendorDocument::class)->execute($owner, $vendor, documentData($type)))->toThrow(BusinessRuleException::class);
    });

    it('tidak dapat diubah staf vendor atau peran tanpa izin', function () {
        $vendor = Vendor::factory()->create();
        $staff = VendorUser::factory()->create(['vendor_id' => $vendor->id, 'role' => VendorUserRole::Staff]);

        foreach ([$staff, internalUser(RoleName::Finance), internalUser(RoleName::Auditor), superAdmin()] as $actor) {
            expect(fn () => app(SaveVendor::class)->execute($actor, ['city' => 'X'], $vendor))->toThrow(AuthorizationException::class);
        }

        actingInVendor($staff);
        $this->get('/vendor/company')->assertOk();
        $this->get('/vendor/company/edit')->assertForbidden();
        livewire(ViewCompany::class)->assertActionHidden('submit')->assertActionHidden('edit');
    });
});

describe('kontak', function () {
    it('dikelola vendor dan menyisakan satu setelah diverifikasi', function () {
        $vendor = activeVendor();
        $owner = actingInVendor($vendor->users()->firstOrFail());
        $manager = fn () => livewire(ContactsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => ViewCompany::class]);

        expect(fn () => app(DeleteVendorContact::class)->execute($owner, $vendor->contacts()->sole()))->toThrow(BusinessRuleException::class);
        $manager()->callTableAction('create', data: ['name' => 'Tanpa kontak'])->assertHasErrors();
        $manager()->callTableAction('create', data: ['name' => 'Andi', 'email' => 'andi@uji.test'])->assertHasNoErrors();
        $manager()->callTableAction('delete', $vendor->contacts()->where('name', 'Rina')->sole());
        expect($vendor->contacts()->pluck('name')->all())->toBe(['Andi']);
    });
});

describe('akun portal', function () {
    it('diundang pengelola dan email terbukti lewat tautan kata sandi', function () {
        Notification::fake();
        $owner = actingInVendor(VendorUser::factory()->create());

        livewire(AccountsRelationManager::class, ['ownerRecord' => $owner->vendor, 'pageClass' => ViewCompany::class])
            ->callTableAction('create', data: ['name' => 'Budi', 'email' => 'budi@uji.test', 'role' => 'staff', 'is_active' => true])->assertHasNoErrors();

        $staff = VendorUser::query()->where('email', 'budi@uji.test')->sole();
        expect($staff->vendor_id)->toBe($owner->vendor_id)->and($staff->hasVerifiedEmail())->toBeFalse();
        Notification::assertSentTo($staff, fn (TemplatedNotification $mail) => str_contains((string) $mail->actionUrl, '/vendor/password-reset'));

        event(new PasswordReset($staff));
        expect($staff->refresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('selalu menyisakan pengelola dan tidak mengizinkan perubahan akun sendiri', function () {
        $owner = VendorUser::factory()->create();
        $data = ['name' => 'X', 'role' => 'staff', 'is_active' => true];

        expect(fn () => app(SaveVendorUser::class)->execute($owner, $owner->vendor, $data, $owner))->toThrow(BusinessRuleException::class, 'akun sendiri')
            ->and(fn () => app(SaveVendorUser::class)->execute($owner, $owner->vendor, [...$data, 'email' => 'lain@uji.test'], $owner))->toThrow(ValidationException::class);

        $second = VendorUser::factory()->create(['vendor_id' => $owner->vendor_id]);
        expect(app(SaveVendorUser::class)->execute($owner, $owner->vendor, $data, $second)->role)->toBe(VendorUserRole::Staff);
    });

    it('tidak dapat menambah akun oleh staf', function () {
        $staff = VendorUser::factory()->create(['role' => VendorUserRole::Staff]);
        app(SaveVendorUser::class)->execute($staff, $staff->vendor, ['name' => 'X', 'email' => 'x@uji.test', 'role' => 'owner', 'is_active' => true]);
    })->throws(AuthorizationException::class);
});
