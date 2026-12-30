<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Actions\ActivateVendor;
use App\Domain\Vendor\Actions\ReviewVendorBankAccount;
use App\Domain\Vendor\Actions\ReviewVendorDocument;
use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Actions\SaveVendorContact;
use App\Domain\Vendor\Actions\SubmitVendorBankAccount;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Actions\SubmitVendorForVerification;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Concurrency');

function internalUser(RoleName ...$roles): User
{
    return User::factory()->withMfa()->role(...$roles)->create()->refresh();
}

function superAdmin(): User
{
    return internalUser(RoleName::SuperAdmin);
}

function actingInAdmin(User $user): User
{
    Filament::setCurrentPanel('admin');
    test()->actingAs($user, 'web');

    return $user;
}

function actingInVendor(VendorUser $user): VendorUser
{
    Filament::setCurrentPanel('vendor');
    test()->actingAs($user, 'vendor');

    return $user;
}

function pdfUpload(string $name = 'berkas.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
}

/** @return array<string, mixed> */
function vendorProfile(array $overrides = []): array
{
    return [
        'name' => 'PT Uji '.fake()->unique()->numerify('####'), 'npwp' => fake()->unique()->numerify('################'), 'nib' => fake()->unique()->numerify('#############'),
        'address' => 'Jalan Contoh 1', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'phone' => '022-1234567', 'email' => 'kantor@contoh.test',
        'categories' => [Category::factory()->create()->id], ...$overrides,
    ];
}

function documentData(VendorDocumentType $type, array $overrides = []): array
{
    return ['type_id' => $type->id, 'number' => 'DOK-'.$type->code, 'file' => pdfUpload(), ...($type->has_expiry ? ['expires_at' => now()->addYear()->toDateString()] : []), ...$overrides];
}

function bankData(array $overrides = []): array
{
    return ['bank_name' => 'Bank Contoh', 'account_number' => '1234567890', 'account_holder' => 'PT Uji', 'file' => pdfUpload(), ...$overrides];
}

/** Akun pengelola dari vendor yang sudah lengkap tetapi belum diajukan. */
function completeVendorOwner(): VendorUser
{
    $owner = VendorUser::factory()->create(['vendor_id' => Vendor::factory()->create(['status' => VendorStatus::Registered])->id]);
    $vendor = app(SaveVendor::class)->execute($owner, vendorProfile(), $owner->vendor);
    app(SaveVendorContact::class)->execute($owner, $vendor, ['name' => 'Rina', 'phone' => '0811-222-333']);
    app(SubmitVendorBankAccount::class)->execute($owner, $vendor, bankData());

    foreach (VendorDocumentType::query()->mandatory()->get() as $type) {
        app(SubmitVendorDocument::class)->execute($owner, $vendor, documentData($type));
    }

    return $owner->refresh();
}

function submittedVendor(): Vendor
{
    $owner = completeVendorOwner();

    return app(SubmitVendorForVerification::class)->execute($owner, $owner->vendor);
}

/** Melalui seluruh alur Action, bukan status yang ditulis langsung. */
function activeVendor(): Vendor
{
    $vendor = submittedVendor();
    $officer = internalUser(RoleName::ProcurementOfficer);

    $vendor->documents()->get()->each(fn ($document) => app(ReviewVendorDocument::class)->execute($officer, $document, true));
    $vendor->bankAccounts()->get()->each(fn ($account) => app(ReviewVendorBankAccount::class)->execute(internalUser(RoleName::Finance), $account, true));

    return app(ActivateVendor::class)->execute($officer, $vendor);
}
