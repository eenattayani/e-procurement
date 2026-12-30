<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Vendor\Actions\DeleteVendorContact;
use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Actions\SaveVendorContact;
use App\Domain\Vendor\Actions\SaveVendorUser;
use App\Domain\Vendor\Actions\SubmitVendorBankAccount;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Actions\SubmitVendorForVerification;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use App\Filament\Shared\Vendors\RelationManagers\BankAccountsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\ContactsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\DocumentsRelationManager;
use App\Filament\Vendor\Resources\Company\Pages\EditCompany;
use App\Filament\Vendor\Resources\Company\Pages\ViewCompany;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->a = completeVendorOwner();
    $this->b = completeVendorOwner();
});

it('mengabaikan ID yang ditebak di halaman portal', function () {
    actingInVendor($this->a);
    $other = $this->b->vendor;

    foreach (['/vendor/company', "/vendor/company?record={$other->id}", '/vendor/company/edit'] as $url) {
        $this->get($url)->assertOk()->assertDontSee($other->name)->assertDontSee((string) $other->npwp);
    }
    foreach (["/vendor/company/{$other->id}", "/vendor/company/{$other->id}/edit", "/vendor/vendors/{$other->id}"] as $url) {
        $this->get($url)->assertNotFound();
    }

    livewire(EditCompany::class, ['record' => $other->id])->assertFormSet(['name' => $this->a->vendor->name]);
    livewire(ViewCompany::class, ['record' => $other->id])->assertSee($this->a->vendor->name)->assertDontSee($other->name);
});

it('menolak vendor di panel internal', function () {
    actingInVendor($this->a);
    $this->get(VendorResource::getUrl('view', ['record' => $this->b->vendor], panel: 'admin'))->assertRedirect('/admin/login');
});

it('menghasilkan 404 untuk berkas milik vendor lain', function () {
    $files = [$this->b->vendor->documents()->firstOrFail()->file, $this->b->vendor->bankAccounts()->firstOrFail()->file];

    foreach ($files as $file) {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->a, 'vendor')->get($file->url())->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->b, 'vendor')->get($file->url())->assertOk();
    }
});

it('menolak seluruh Policy untuk data vendor lain', function (string $ability) {
    $vendor = $this->b->vendor;
    $records = [$vendor, $vendor->documents()->first(), $vendor->bankAccounts()->first(), $vendor->contacts()->first(), $this->b];

    foreach ($records as $record) {
        expect(Gate::forUser($this->a)->allows($ability, $record))->toBeFalse()
            ->and(Gate::forUser($this->b)->allows($ability, $record))->toBeTrue();
    }
})->with(['view', 'update']);

it('menolak Action atas vendor lain', function () {
    $other = $this->b->vendor;
    $type = VendorDocumentType::query()->firstOrFail();
    $attempts = [
        fn () => app(SaveVendor::class)->execute($this->a, ['city' => 'X'], $other),
        fn () => app(SaveVendorContact::class)->execute($this->a, $other, ['name' => 'X', 'phone' => '0811222333']),
        fn () => app(DeleteVendorContact::class)->execute($this->a, $other->contacts()->firstOrFail()),
        fn () => app(SaveVendorUser::class)->execute($this->a, $other, ['name' => 'X', 'email' => 'x@uji.test', 'role' => 'owner', 'is_active' => true]),
        fn () => app(SubmitVendorDocument::class)->execute($this->a, $other, documentData($type)),
        fn () => app(SubmitVendorBankAccount::class)->execute($this->a, $other, bankData()),
        fn () => app(SubmitVendorForVerification::class)->execute($this->a, $other),
    ];

    foreach ($attempts as $attempt) {
        expect($attempt)->toThrow(AuthorizationException::class);
    }

    // Vendor sendiri, tetapi data anak milik vendor lain.
    expect(fn () => app(SaveVendorContact::class)->execute($this->a, $this->a->vendor, ['name' => 'X', 'phone' => '0811222333'], $other->contacts()->firstOrFail()))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(SaveVendorUser::class)->execute($this->a, $this->a->vendor, ['name' => 'X', 'role' => 'staff', 'is_active' => false], $this->b))->toThrow(ModelNotFoundException::class);
});

it('tidak menampilkan atau memproses baris vendor lain di tabel portal', function () {
    actingInVendor($this->a);
    $own = ['ownerRecord' => $this->a->vendor, 'pageClass' => ViewCompany::class];

    livewire(DocumentsRelationManager::class, $own)->assertCanSeeTableRecords($this->a->vendor->documents)->assertCanNotSeeTableRecords($this->b->vendor->documents)
        ->assertTableActionHidden('approve', $this->a->vendor->documents->first());
    livewire(BankAccountsRelationManager::class, $own)->assertCanNotSeeTableRecords($this->b->vendor->bankAccounts);

    $contact = $this->b->vendor->contacts()->firstOrFail();
    try {
        livewire(ContactsRelationManager::class, $own)->callTableAction('delete', $contact->id);
    } catch (Throwable) {
        // Filament menolak record di luar relasi. Yang diperiksa adalah datanya tetap ada.
    }
    expect($contact->fresh())->not->toBeNull();
});

it('memberi petugas akses sesuai peran', function () {
    actingInAdmin(internalUser(RoleName::Requester));
    $this->get(VendorResource::getUrl())->assertForbidden();
    $this->get(VendorResource::getUrl('view', ['record' => $this->a->vendor]))->assertForbidden();

    $this->flushSession();
    actingInAdmin(internalUser(RoleName::Finance));
    $this->get(VendorResource::getUrl('view', ['record' => $this->a->vendor]))->assertOk();
    $this->get(VendorResource::getUrl('create'))->assertForbidden();
    $this->get(VendorResource::getUrl('edit', ['record' => $this->a->vendor]))->assertForbidden();
});

it('langsung menolak akun vendor yang dinonaktifkan', function () {
    $staff = VendorUser::factory()->create(['vendor_id' => $this->a->vendor_id, 'is_active' => false]);
    $file = $this->a->vendor->documents()->firstOrFail()->file;
    actingInVendor($staff);
    $this->get('/vendor/company')->assertForbidden();
    $this->get($file->url())->assertNotFound();
});
