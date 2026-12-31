<?php

use App\Domain\Administration\Actions\CreateInitialAdmin;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Installation\Actions\CompleteInstallation;
use App\Domain\Installation\InstallationState;
use App\Domain\Installation\Models\Installation;
use App\Filament\Install\InstallWizard;
use App\Http\Middleware\EnsureInstalled;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

const INSTALL_CODE = 'kode-instalasi-uji-123';

beforeEach(function () {
    $this->withMiddleware(EnsureInstalled::class);
    config(['installation.token' => INSTALL_CODE]);
});

function installData(array $overrides = []): array
{
    return [
        'admin' => ['name' => 'Ayu Admin', 'email' => 'Ayu@klien.test', 'password' => 'KataSandiKuat1'],
        'settings' => ['identity.product_name' => 'Pengadaan Kita', 'identity.company_name' => 'PT Klien Uji', 'mail.host' => 'smtp.klien.test', 'mail.password' => 'rahasia-smtp', 'mail.port' => 587, 'mail.scheme' => 'smtp'],
        'divisions' => [['code' => 'ops', 'name' => 'Operasional'], ['code' => 'KEU', 'name' => 'Keuangan']],
        'modules' => ['planning' => true, 'tendering' => false, 'contract' => true, 'vendor_performance' => true, 'rest_api' => false],
        ...$overrides,
    ];
}

it('mengalihkan semua halaman ke wizard sebelum dipasang, lalu mengunci wizard selamanya', function () {
    foreach (['/', '/admin', '/admin/login', '/vendor/login', '/vendor/register'] as $url) {
        $this->get($url)->assertRedirect(route('install'));
    }

    $this->getJson('/api/v1/vendors')->assertStatus(503);
    $this->get('/up')->assertOk();
    $this->get('/install')->assertOk()->assertSee('Kode instalasi');

    app(CompleteInstallation::class)->execute(installData(), INSTALL_CODE);

    $this->get('/install')->assertNotFound();
    $this->get('/admin/login')->assertOk()->assertSee('Pengadaan Kita');

    // Tetap terkunci walau akunnya hilang.
    Schema::withoutForeignKeyConstraints(fn () => DB::table('users')->delete());
    expect(app(InstallationState::class)->isInstalled())->toBeTrue();
    $this->get('/install')->assertNotFound();
    expect(fn () => app(CompleteInstallation::class)->execute(installData(), INSTALL_CODE))->toThrow(BusinessRuleException::class);
});

it('menyimpan semua isian dalam satu langkah', function () {
    $manager = Role::query()->where('name', RoleName::ProcurementManager->value)->sole();
    $user = app(CompleteInstallation::class)->execute(installData(['rules' => [
        ['document_type' => 'purchase_requisition', 'name' => 'Semua PR', 'min_amount' => '0', 'max_amount' => null, 'steps' => [['approver_type' => 'role', 'role_id' => $manager->id]]],
        ['document_type' => 'purchase_order', 'name' => 'PO sampai Rp200 juta', 'min_amount' => '0', 'max_amount' => '200000000', 'steps' => [['approver_type' => 'role', 'role_id' => $manager->id, 'sla_days' => 5]]],
    ]]), INSTALL_CODE);
    $settings = app(Settings::class);
    $modules = app(Modules::class);

    expect($user->email)->toBe('ayu@klien.test')->and($user->isSuperAdmin())->toBeTrue()->and(Hash::check('KataSandiKuat1', $user->password))->toBeTrue()
        ->and($settings->string('identity.company_name'))->toBe('PT Klien Uji')->and($settings->get('mail.password'))->toBe('rahasia-smtp')
        ->and(Division::query()->orderBy('id')->pluck('code')->all())->toBe(['OPS', 'KEU'])
        ->and($modules->isEnabled(Module::Tendering))->toBeFalse()->and($modules->isEnabled(Module::Planning))->toBeTrue()->and($modules->isEnabled(Module::RestApi))->toBeFalse()
        ->and(ApprovalRule::query()->count())->toBe(2)
        ->and(ApprovalRule::query()->where('document_type', ApprovalDocumentType::PurchaseOrder)->sole()->steps->sole()->sla_days)->toBe(5)
        ->and(Installation::query()->count())->toBe(1);

    $audit = AuditEntry::query()->where('event', 'installation.completed')->sole();
    expect($audit->causer_id)->toBe($user->id)
        ->and(AuditEntry::query()->get()->toJson())->not->toContain('rahasia-smtp', 'KataSandiKuat1', INSTALL_CODE);
});

it('tidak menyimpan apa pun bila satu bagian ditolak dan menyebut bagiannya', function (array $overrides, string $key) {
    $rules = ApprovalRule::query()->count();

    try {
        app(CompleteInstallation::class)->execute(installData($overrides), INSTALL_CODE);
        $this->fail('Seharusnya ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($key);
    }

    expect(User::query()->count())->toBe(0)->and(Division::query()->count())->toBe(0)->and(ApprovalRule::query()->count())->toBe($rules)
        ->and(app(Settings::class)->string('identity.company_name'))->toBe('Perusahaan Anda')->and(app(InstallationState::class)->isInstalled())->toBeFalse();
})->with([
    'kata sandi lemah' => [['admin' => ['name' => 'A', 'email' => 'a@klien.test', 'password' => 'lemah']], 'admin.password'],
    'tanpa divisi' => [['divisions' => []], 'divisions'],
    'kode divisi ganda' => [['divisions' => [['code' => 'A', 'name' => 'Satu'], ['code' => 'a', 'name' => 'Dua']]], 'divisions.1.code'],
    'warna salah' => [['settings' => ['identity.primary_color' => 'merah']], 'settings.identity__primary_color'],
    'matriks salah' => [['rules' => [['document_type' => 'purchase_requisition', 'name' => 'PR', 'steps' => []]]], 'rules.0.steps'],
    'matriks kosong' => [['rules' => []], 'rules'],
]);

it('menolak kode instalasi yang salah, kosong, atau terlalu pendek', function (?string $configured, mixed $given) {
    config(['installation.token' => $configured]);
    expect(fn () => app(CompleteInstallation::class)->execute(installData(), $given))->toThrow(ValidationException::class);
    expect(User::query()->count())->toBe(0);
})->with([
    'salah' => [INSTALL_CODE, 'kode-yang-salah-sekali'], 'tidak diisi' => [INSTALL_CODE, null],
    'belum diatur di server' => [null, ''], 'terlalu pendek di server' => ['pendek', 'pendek'],
]);

it('membatasi percobaan kode per IP', function () {
    foreach (range(1, 5) as $attempt) {
        expect(fn () => app(InstallationState::class)->verifyCode('salah', '10.0.0.1'))->toThrow(ValidationException::class, 'salah');
    }

    expect(fn () => app(InstallationState::class)->verifyCode(INSTALL_CODE, '10.0.0.1'))->toThrow(ValidationException::class, 'Terlalu banyak');
    app(InstallationState::class)->verifyCode(INSTALL_CODE, '10.0.0.2');
});

it('terkunci bila admin dibuat lewat perintah artisan', function () {
    app(CreateInitialAdmin::class)->execute('Admin', 'admin@klien.test', 'KataSandiKuat1');
    expect(Installation::query()->count())->toBe(1);
    $this->get('/install')->assertNotFound();
});

it('berjalan dari layar sampai masuk ke halaman login', function () {
    $page = livewire(InstallWizard::class);
    // Nomor langkah dipegang browser, sehingga test menyebutnya sendiri.
    $next = fn (int $step) => $page->call('callSchemaComponentMethod', 'form.data::wizard', 'nextStep', [$step]);

    $page->fillForm(['code' => 'salah']);
    $next(0)->assertHasFormErrors(['code']);
    $page->fillForm(['code' => INSTALL_CODE, 'settings.identity__company_name' => 'PT Layar Uji']);
    $next(0)->assertHasNoFormErrors()->assertDispatched('next-wizard-step');
    $page->fillForm(['admin' => ['name' => 'Ayu', 'email' => 'ayu@klien.test', 'password' => 'KataSandiKuat1', 'password_confirmation' => 'Berbeda12345']]);
    $next(1)->assertHasFormErrors(['admin.password_confirmation']);
    $page->fillForm(['admin' => ['password_confirmation' => 'KataSandiKuat1']]);
    $next(1)->assertHasNoFormErrors();
    $page->set('data.divisions', ['a' => ['code' => 'ops', 'name' => 'Operasional']])
        ->fillForm(['modules' => ['contract' => false]])
        ->call('install')->assertHasNoFormErrors()->assertRedirect('/admin/login');

    expect(User::query()->sole()->email)->toBe('ayu@klien.test')->and(app(Settings::class)->string('identity.company_name'))->toBe('PT Layar Uji')
        ->and(app(Modules::class)->isEnabled(Module::Contract))->toBeFalse()->and(ApprovalRule::query()->count())->toBe(14)
        ->and(Division::query()->sole()->code)->toBe('OPS')->and(json_encode($page->get('data')))->not->toContain('KataSandiKuat1');
});

it('menolak kiriman dari halaman yang masih terbuka setelah instalasi selesai', function () {
    $page = livewire(InstallWizard::class);
    app(CompleteInstallation::class)->execute(installData(), INSTALL_CODE);
    $page->call('install')->assertNotFound();
    expect(User::query()->count())->toBe(1);
});
