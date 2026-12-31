<?php

use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Actions\SaveRole;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SaveApprovalRule;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Installation\Actions\ExportProfile;
use App\Domain\Installation\Actions\ImportProfile;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Installation\Profile\ProfileFile;
use App\Domain\Installation\Profile\ProfileReader;
use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Actions\SaveHoliday;
use App\Domain\Master\Actions\SavePaymentTerm;
use App\Domain\Master\Actions\SaveTax;
use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Master\Models\Category;
use App\Domain\Performance\Actions\SavePerformanceCriteria;
use App\Filament\Admin\Pages\ManageProfile;
use App\Support\Audit\AuditEntry;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Modules\SetModuleState;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Numbering\DocumentType;
use App\Support\Numbering\SaveNumberFormat;
use App\Support\Settings\Settings;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\DocumentTemplate;
use App\Support\Templates\SaveTemplate;
use App\Support\Templates\TemplateCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Livewire\livewire;

/** Konfigurasi yang berbeda dari bawaan di setiap bagian. */
function configureEverything(User $admin): void
{
    app(UpdateSettings::class)->execute($admin, [
        'identity.company_name' => 'PT Sumber', 'mail.host' => 'smtp.sumber.test', 'mail.password' => 'RahasiaSmtp99', 'procurement.direct_max' => '25000000', 'approval.sla_days' => 5,
    ]);
    $role = app(SaveRole::class)->execute($admin, ['label' => 'Manajer Cabang', 'permissions' => [Permission::RequisitionsView->value]]);
    app(UpdateSettings::class)->execute($admin, ['security.mfa_required_roles' => ['super_admin', $role->name]]);
    app(SaveDivision::class)->execute($admin, ['code' => 'CAB', 'name' => 'Cabang', 'is_active' => true]);
    app(SaveApprovalRule::class)->execute($admin, [
        'document_type' => 'purchase_requisition', 'name' => 'PR cabang', 'division_id' => Division::query()->where('code', 'CAB')->value('id'), 'min_amount' => '0', 'max_amount' => null, 'is_active' => true,
        'steps' => [['approver_type' => 'division_head'], ['approver_type' => 'role', 'role_id' => $role->id, 'sla_days' => 3]],
    ]);
    app(SaveNumberFormat::class)->execute($admin, DocumentNumberFormat::query()->where('document_type', DocumentType::PurchaseOrder)->sole(), ['pattern' => 'SPK/{YYYY}/{MM}/{SEQ}', 'reset_period' => 'monthly', 'padding' => 5]);
    app(SaveTemplate::class)->execute($admin, TemplateCode::AccountCreated, ['subject' => 'Akun {{ nama_perusahaan }}', 'body' => 'Halo {{ nama }}']);
    app(SaveCustomFieldDefinition::class)->execute($admin, ['entity' => 'purchase_requisition', 'key' => 'proyek', 'label' => 'Proyek', 'type' => 'select', 'options' => ['A', 'B']]);
    $parent = app(SaveCategory::class)->execute($admin, ['code' => 'ZZ-INDUK', 'name' => 'Induk', 'type' => 'goods', 'is_active' => true]);
    app(SaveCategory::class)->execute($admin, ['code' => 'AA-ANAK', 'name' => 'Anak', 'type' => 'goods', 'parent_id' => $parent->id, 'is_active' => true]);
    app(SaveUnit::class)->execute($admin, ['code' => 'KG', 'name' => 'Kilogram', 'decimal_places' => 2, 'is_active' => true]);
    app(SaveTax::class)->execute($admin, ['code' => 'PPN', 'name' => 'PPN', 'kind' => 'addition', 'rate' => '12', 'base_numerator' => 11, 'base_denominator' => 12, 'valid_from' => '2025-01-01', 'valid_until' => null, 'is_active' => true]);
    app(SavePaymentTerm::class)->execute($admin, ['code' => 'NET30', 'name' => '30 hari', 'due_days' => 30, 'is_active' => true]);
    app(SaveHoliday::class)->execute($admin, ['date' => '2027-08-17', 'name' => 'Hari Kemerdekaan']);
    app(SavePerformanceCriteria::class)->execute($admin, [['name' => 'Kualitas', 'weight' => '60', 'source' => 'quality'], ['name' => 'Kesigapan', 'weight' => '40', 'source' => 'manual']]);
    app(SetModuleState::class)->execute($admin, Module::VendorPerformance, false);
}

/** Mengosongkan database seperti instalasi lain yang baru dipasang. */
function freshInstallation(): User
{
    DB::rollBack();
    DB::beginTransaction();
    app(Settings::class)->flush();
    app(Modules::class)->flush();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return superAdmin();
}

/** @param array<string, mixed> $sections */
function profileJson(array $sections, array $overrides = []): string
{
    return json_encode(['format' => ProfileFile::FORMAT, 'schema_version' => 1, 'app_version' => '0.7.0', 'sections' => $sections, ...$overrides], JSON_THROW_ON_ERROR);
}

it('membawa seluruh konfigurasi ke instalasi lain', function () {
    configureEverything($admin = superAdmin());
    $json = app(ExportProfile::class)->execute($admin, ProfileSection::cases());
    $export = fn (User $user): array => json_decode(app(ExportProfile::class)->execute($user, ProfileSection::cases()), true)['sections'];

    $other = freshInstallation();
    expect(Division::query()->where('code', 'CAB')->exists())->toBeFalse();
    $report = app(ImportProfile::class)->execute($other, $json, ProfileSection::cases());

    $source = json_decode($json, true)['sections'];
    $target = $export($other);
    // Nama internal peran buatan sendiri dibuat ulang, sedangkan rujukannya ikut disesuaikan.
    $local = Role::query()->where('label', 'Manajer Cabang')->sole()->name;
    $foreign = collect($source['roles'])->firstWhere('label', 'Manajer Cabang')['name'];
    expect($local)->not->toBe($foreign)
        ->and($target)->toBe(json_decode(str_replace($foreign, $local, json_encode($source)), true))
        ->and($report->notes)->toBe([])->and($report->changes['divisions']['added'])->toBe(['Cabang'])
        ->and(app(Settings::class)->string('identity.company_name'))->toBe('PT Sumber')
        ->and(app(Modules::class)->isEnabled(Module::VendorPerformance))->toBeFalse()
        ->and(Category::query()->where('code', 'AA-ANAK')->sole()->parent?->code)->toBe('ZZ-INDUK')
        ->and(AuditEntry::query()->where('event', 'profile.imported')->count())->toBe(1);

    // Penerapan kedua tidak mengubah apa pun dan tidak menambah versi template.
    app(SetModuleState::class)->execute($other, Module::VendorPerformance, true);
    $again = app(ImportProfile::class)->execute($other, $json, array_filter(ProfileSection::cases(), fn (ProfileSection $section): bool => $section !== ProfileSection::Modules));
    expect($again->isEmpty())->toBeTrue()->and(DocumentTemplate::query()->count())->toBe(1);
});

it('tidak pernah memuat kata sandi, token, akun, atau data transaksi', function () {
    configureEverything($admin = superAdmin());
    $json = app(ExportProfile::class)->execute($admin, ProfileSection::cases());

    expect($json)->not->toContain('RahasiaSmtp99')->not->toContain('mail.password')->not->toContain($admin->email)->not->toContain($admin->password)
        ->and(array_keys(json_decode($json, true)))->toBe(['format', 'schema_version', 'app_version', 'exported_at', 'sections'])
        ->and(AuditEntry::query()->where('event', 'profile.exported')->exists())->toBeTrue();
});

it('hanya menampilkan perubahan saat pratinjau', function () {
    $admin = superAdmin();
    $before = array_map(fn (ProfileSection $section): array => app(ProfileReader::class)->rows($section), ProfileSection::cases());
    $report = app(ImportProfile::class)->execute($admin, profileJson([
        'divisions' => [['code' => 'BARU', 'name' => 'Baru', 'is_active' => true]], 'settings' => ['approval.sla_days' => 9], 'modules' => ['tendering' => false],
        'roles' => [['name' => 'requester', 'label' => 'Pemohon', 'permissions' => []]],
    ]), ProfileSection::cases(), isPreview: true);

    expect($report->changes['divisions']['added'])->toBe(['Baru'])->and($report->changes['settings']['changed'])->toHaveCount(1)->and($report->changes['modules']['changed'])->toHaveCount(1)
        ->and(array_map(fn (ProfileSection $section): array => app(ProfileReader::class)->rows($section), ProfileSection::cases()))->toBe($before)
        ->and(internalUser(RoleName::Requester)->can(Permission::RequisitionsCreate->value))->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'profile.imported')->exists())->toBeFalse();
});

it('hanya menerapkan bagian yang dipilih', function () {
    $json = profileJson(['divisions' => [['code' => 'BARU', 'name' => 'Baru', 'is_active' => true]], 'identity' => ['identity.company_name' => 'PT Lain']]);
    app(ImportProfile::class)->execute(superAdmin(), $json, [ProfileSection::Divisions]);

    expect(Division::query()->where('code', 'BARU')->exists())->toBeTrue()->and(app(Settings::class)->string('identity.company_name'))->toBe('Perusahaan Anda');
});

it('mempertahankan kepala divisi yang sudah ditetapkan', function () {
    $division = (new Workplace)->division;
    app(ImportProfile::class)->execute(superAdmin(), profileJson(['divisions' => [['code' => $division->code, 'name' => 'Nama baru', 'is_active' => true]]]), [ProfileSection::Divisions]);

    expect($division->refresh()->name)->toBe('Nama baru')->and($division->head_user_id)->not->toBeNull();
});

it('melewati isi yang tidak dikenal atau terlarang dan melaporkannya', function () {
    $report = app(ImportProfile::class)->execute(superAdmin(), profileJson([
        'mail' => ['mail.password' => 'Selundupan1', 'mail.host' => 'smtp.lain.test'], 'settings' => ['fitur.masa_depan' => 1, 'mail.password' => 'x'],
        'modules' => ['modul_baru' => true], 'roles' => [['name' => 'super_admin', 'label' => 'X', 'permissions' => []], ['name' => 'finance', 'label' => 'Finance', 'permissions' => ['izin.baru', 'invoices.view']]],
        'number_formats' => [['document_type' => 'surat_cinta', 'pattern' => '{SEQ}']], 'templates' => [['code' => 'tak_ada', 'subject' => 'a', 'body' => 'b']],
    ]), ProfileSection::cases());

    expect($report->notes)->toHaveCount(8)->and(app(Settings::class)->get('mail.password'))->toBeNull()->and(app(Settings::class)->get('mail.host'))->toBe('smtp.lain.test')
        ->and(Role::query()->where('name', 'finance')->sole()->permissions->pluck('name')->all())->toBe(['invoices.view']);
});

it('membatalkan semuanya bila satu baris ditolak dan menyebut barisnya', function (array $sections, string $message) {
    $rules = ApprovalRule::query()->count();
    $json = profileJson(['divisions' => [['code' => 'BARU', 'name' => 'Baru', 'is_active' => true]], ...$sections]);

    expect(fn () => app(ImportProfile::class)->execute(superAdmin(), $json, ProfileSection::cases()))->toThrow(ValidationException::class, $message);
    expect(Division::query()->where('code', 'BARU')->exists())->toBeFalse()->and(ApprovalRule::query()->count())->toBe($rules)
        ->and(app(Settings::class)->integer('approval.sla_days'))->toBe(2);
})->with([
    'pengguna tidak ada' => [['approval_rules' => [['document_type' => 'invoice', 'name' => 'Invoice', 'steps' => [['approver_type' => 'user', 'user' => 'hantu@contoh.test']]]]], 'hantu@contoh.test'],
    'peran tidak ada' => [['approval_rules' => [['document_type' => 'invoice', 'name' => 'Invoice', 'steps' => [['approver_type' => 'role', 'role' => 'custom_x', 'role_label' => 'Direksi']]]]], 'Direksi'],
    'divisi tidak ada' => [['approval_rules' => [['document_type' => 'purchase_requisition', 'name' => 'PR', 'division' => 'NIHIL', 'steps' => []]]], 'NIHIL'],
    'matriks kosong' => [['approval_rules' => []], 'tidak boleh kosong'],
    'nilai pengaturan salah' => [['settings' => ['approval.sla_days' => 999]], 'Pengaturan umum'],
    'format nomor salah' => [['settings' => ['approval.sla_days' => 7], 'number_formats' => [['document_type' => DocumentType::PurchaseOrder->value, 'pattern' => 'TANPA-URUT', 'reset_period' => 'never', 'padding' => 4]]], 'SEQ'],
    'kategori melingkar' => [['categories' => [['code' => 'A', 'name' => 'A', 'type' => 'goods', 'is_active' => true, 'parent' => 'B'], ['code' => 'B', 'name' => 'B', 'type' => 'goods', 'is_active' => true, 'parent' => 'A']]], 'melingkar'],
]);

it('menolak berkas yang bukan profil', function (string $json, string $message) {
    expect(fn () => app(ImportProfile::class)->execute(superAdmin(), $json, ProfileSection::cases()))->toThrow(ValidationException::class, $message);
})->with([
    'bukan JSON' => ['{salah', 'JSON'],
    'JSON lain' => ['{"a":1}', 'bukan profil'],
    'versi lebih baru' => [fn () => profileJson([], ['schema_version' => 2, 'app_version' => '9.0.0']), '9.0.0'],
    'susunan salah' => [fn () => profileJson(['divisions' => ['OPS']]), 'Divisi'],
    'tanpa bagian yang dipilih' => [fn () => profileJson([]), 'tidak memuat'],
    'terlalu besar' => [fn () => str_repeat(' ', ProfileFile::MAX_KILOBYTES * 1024 + 1), 'terlalu besar'],
]);

it('hanya untuk pengelola konfigurasi', function (RoleName $role) {
    $user = actingInAdmin(internalUser($role));

    expect(fn () => app(ExportProfile::class)->execute($user, ProfileSection::cases()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ImportProfile::class)->execute($user, profileJson(['divisions' => []]), ProfileSection::cases()))->toThrow(AuthorizationException::class);
    $this->get(ManageProfile::getUrl())->assertForbidden();
})->with([RoleName::Auditor, RoleName::ProcurementManager, RoleName::Requester]);

it('berjalan dari layar', function () {
    actingInAdmin(superAdmin());
    $this->get(ManageProfile::getUrl())->assertOk();
    $upload = fn (string $json): UploadedFile => UploadedFile::fake()->createWithContent('profil.json', $json);

    livewire(ManageProfile::class)->callAction('export', ['sections' => ['divisions']])->assertHasNoActionErrors()->assertFileDownloaded();
    $page = livewire(ManageProfile::class)->assertActionHidden('apply')
        ->set('data.file', [$upload(profileJson(['divisions' => [['code' => 'BARU', 'name' => 'Divisi Baru', 'is_active' => true]], 'modules' => ['asing' => true]]))])
        ->call('check')->assertHasNoErrors()->assertSee('Divisi Baru')->assertSee('asing');
    expect(Division::query()->where('code', 'BARU')->exists())->toBeFalse();

    $page->callAction('apply')->assertNotified('Profil diterapkan');
    expect(Division::query()->where('code', 'BARU')->exists())->toBeTrue();

    livewire(ManageProfile::class)->set('data.file', [$upload('{salah')])->call('check')->assertHasErrors(['data.file']);
    // Mengganti pilihan setelah pemeriksaan mewajibkan pemeriksaan ulang.
    $page->set('data.file', [$upload(profileJson(['divisions' => [['code' => 'LAGI', 'name' => 'Lagi', 'is_active' => true]]]))])->call('check')->assertActionVisible('apply')
        ->set('data.sections', ['divisions'])->assertActionHidden('apply');
});
