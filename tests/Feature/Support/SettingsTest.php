<?php

use App\Domain\Administration\Enums\RoleName;
use App\Filament\Admin\Pages\ManageSettings;
use App\Support\Audit\AuditEntry;
use App\Support\Audit\RecordActivity;
use App\Support\Files\PrivateFile;
use App\Support\Settings\MailSettings;
use App\Support\Settings\Setting;
use App\Support\Settings\Settings;
use App\Support\Settings\UpdateSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

it('memakai default lalu nilai yang disimpan, sesuai tipenya', function () {
    $settings = app(Settings::class);
    expect($settings->get('security.login_max_attempts'))->toBe(5);

    app(UpdateSettings::class)->execute(superAdmin(), ['security.login_max_attempts' => '7', 'security.vendor_mfa_required' => '1']);

    expect($settings->get('security.login_max_attempts'))->toBe(7)
        ->and($settings->get('security.vendor_mfa_required'))->toBeTrue();
});

it('menolak kunci tidak dikenal', fn () => app(UpdateSettings::class)->execute(superAdmin(), ['tidak.ada' => 1]))->throws(InvalidArgumentException::class);

it('menolak nilai tidak valid', function (string $key, mixed $value) {
    app(UpdateSettings::class)->execute(superAdmin(), [$key => $value]);
})->with([
    ['identity.primary_color', 'merah'],
    ['identity.timezone', 'Bulan/Kawah'],
    ['security.login_max_attempts', 0],
    ['security.mfa_required_roles', ['peran_palsu']],
    ['identity.logo', 'uuid-karangan'],
])->throws(ValidationException::class);

it('menolak pengguna tanpa izin kelola', function () {
    app(UpdateSettings::class)->execute(internalUser(RoleName::Auditor), ['identity.product_name' => 'X']);
})->throws(AuthorizationException::class);

it('mengenkripsi nilai rahasia dan tidak membocorkannya', function () {
    $admin = superAdmin();
    app(UpdateSettings::class)->execute($admin, ['mail.password' => 'sandi-smtp']);

    expect(app(Settings::class)->get('mail.password'))->toBe('sandi-smtp')
        ->and(Setting::query()->where('key', 'mail.password')->sole()->value)->not->toContain('sandi-smtp')
        ->and(AuditEntry::query()->where('event', 'settings.updated')->sole()->attribute_changes['attributes']['mail.password'])->toBe(RecordActivity::MASK);

    // Dikosongkan berarti tidak diubah.
    app(UpdateSettings::class)->execute($admin, ['mail.password' => '']);
    expect(app(Settings::class)->get('mail.password'))->toBe('sandi-smtp');

    actingInAdmin($admin);
    $this->get(ManageSettings::getUrl())->assertOk()->assertDontSee('sandi-smtp');
});

it('disimpan lewat layar dan mengubah identitas aplikasi', function () {
    Storage::fake('private');
    actingInAdmin(superAdmin());

    livewire(ManageSettings::class)
        ->fillForm([
            'identity__product_name' => 'Pengadaan Kita',
            'identity__company_name' => 'PT Contoh',
            'identity__primary_color' => '#008000',
            'identity__logo' => UploadedFile::fake()->image('logo.png'),
        ])
        ->call('save')->assertHasNoFormErrors()->assertNotified();

    expect(PrivateFile::query()->where('collection', 'branding')->count())->toBe(1);
    auth('web')->logout();
    $this->get('/admin/login')->assertOk()->assertSee('branding/logo')->assertSee('Pengadaan Kita');
    $this->get('/branding/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('/branding/favicon')->assertNotFound();

    actingInAdmin(superAdmin());
    livewire(ManageSettings::class)->assertSee('Terpasang saat ini')->callAction('remove_logo')->assertNotified()->assertActionHidden('remove_logo');
    $this->get('/branding/logo')->assertNotFound();
});

it('tidak menampilkan tombol simpan dan menolak simpan untuk Auditor', function () {
    actingInAdmin(internalUser(RoleName::Auditor));
    livewire(ManageSettings::class)->assertDontSee('Simpan')->call('save')->assertForbidden();
    expect(Setting::query()->count())->toBe(0);
});

it('menerapkan SMTP dari pengaturan hanya bila diisi', function () {
    config(['mail.apply_settings_in_tests' => true]);
    app(MailSettings::class)->apply();
    expect(config('mail.default'))->toBe('array');

    app(UpdateSettings::class)->execute(superAdmin(), ['mail.host' => 'smtp.contoh.test', 'mail.password' => 'abc']);
    app(MailSettings::class)->apply();
    expect(config('mail.default'))->toBe('smtp')->and(config('mail.mailers.smtp.host'))->toBe('smtp.contoh.test')->and(config('mail.mailers.smtp.password'))->toBe('abc');
});
