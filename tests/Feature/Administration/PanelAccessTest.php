<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Admin\Pages\ManageModules;
use App\Filament\Admin\Pages\ManageSettings;
use App\Filament\Admin\Pages\ManageTemplates;
use App\Filament\Admin\Resources\AuditEntries\AuditEntryResource;
use App\Filament\Admin\Resources\CustomFields\CustomFieldResource;
use App\Filament\Admin\Resources\Divisions\DivisionResource;
use App\Filament\Admin\Resources\LoginLogs\LoginLogResource;
use App\Filament\Admin\Resources\NumberFormats\NumberFormatResource;
use App\Filament\Admin\Resources\Roles\RoleResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Support\Settings\UpdateSettings;

$pages = [
    'pengguna' => fn () => UserResource::getUrl(panel: 'admin'),
    'divisi' => fn () => DivisionResource::getUrl(panel: 'admin'),
    'peran' => fn () => RoleResource::getUrl(panel: 'admin'),
    'field tambahan' => fn () => CustomFieldResource::getUrl(panel: 'admin'),
    'format nomor' => fn () => NumberFormatResource::getUrl(panel: 'admin'),
    'audit' => fn () => AuditEntryResource::getUrl(panel: 'admin'),
    'log login' => fn () => LoginLogResource::getUrl(panel: 'admin'),
    'pengaturan' => fn () => ManageSettings::getUrl(panel: 'admin'),
    'modul' => fn () => ManageModules::getUrl(panel: 'admin'),
    'template' => fn () => ManageTemplates::getUrl(panel: 'admin'),
];

it('mengarahkan tamu ke halaman masuk', function (string $path) {
    $this->get("/{$path}")->assertRedirect("/{$path}/login");
    $this->get("/{$path}/login")->assertOk();
})->with(['admin', 'vendor']);

it('menampilkan halaman depan', fn () => $this->get('/')->assertOk()->assertSee('E-Procurement'));

it('membuka semua halaman admin untuk Super Administrator', function (Closure $url) {
    actingInAdmin(superAdmin());
    $this->get($url())->assertOk();
})->with($pages);

it('menolak halaman admin untuk peran tanpa izin', function (Closure $url) {
    actingInAdmin(internalUser(RoleName::Requester));
    $this->get($url())->assertForbidden();
})->with($pages);

it('memberi Auditor akses baca saja', function () {
    actingInAdmin(internalUser(RoleName::Auditor));

    $this->get(UserResource::getUrl())->assertOk();
    $this->get(UserResource::getUrl('create'))->assertForbidden();
    $this->get(AuditEntryResource::getUrl())->assertOk();
});

it('memisahkan akun internal dan vendor', function () {
    $this->actingAs(superAdmin(), 'web')->get('/vendor')->assertRedirect('/vendor/login');
    auth('web')->logout();
    $this->actingAs(VendorUser::factory()->create(), 'vendor')->get('/admin')->assertRedirect('/admin/login');
});

it('langsung memutus akses akun nonaktif', function () {
    $user = superAdmin();
    actingInAdmin($user);
    $this->get('/admin')->assertOk();

    $user->forceFill(['is_active' => false])->save();
    $this->get('/admin')->assertForbidden();
});

it('mewajibkan verifikasi email vendor', function () {
    actingInVendor(VendorUser::factory()->create(['email_verified_at' => null]));
    $this->get('/vendor')->assertRedirectContains('email-verification');
});

describe('2FA', function () {
    it('wajib untuk peran yang diatur', function () {
        actingInAdmin(User::factory()->role(RoleName::Finance)->create());
        $this->get('/admin')->assertRedirectContains('multi-factor-authentication');
        $this->followingRedirects()->get('/admin')->assertOk();
    });

    it('tidak wajib untuk peran lain', function () {
        actingInAdmin(User::factory()->role(RoleName::Requester)->create());
        $this->get('/admin')->assertOk();
    });

    it('mengikuti perubahan pengaturan', function () {
        app(UpdateSettings::class)->execute(superAdmin(), ['security.mfa_required_roles' => ['requester']]);

        actingInAdmin(User::factory()->role(RoleName::Finance)->create());
        $this->get('/admin')->assertOk();

        $this->flushSession();
        actingInAdmin(User::factory()->role(RoleName::Requester)->create());
        $this->get('/admin')->assertRedirectContains('multi-factor-authentication');
    });

    it('dapat diwajibkan untuk vendor', function () {
        actingInVendor(VendorUser::factory()->create());
        $this->get('/vendor')->assertOk();

        app(UpdateSettings::class)->execute(superAdmin(), ['security.vendor_mfa_required' => true]);
        $this->get('/vendor')->assertRedirectContains('multi-factor-authentication');
    });

    it('menyimpan secret terenkripsi', function () {
        $user = superAdmin();
        expect($user->getRawOriginal('app_authentication_secret'))->not->toContain('JBSWY3DPEHPK3PXP')
            ->and($user->toArray())->not->toHaveKey('app_authentication_secret');
    });
});

it('tidak mengirim nama pengguna ke layanan avatar luar', function () {
    $user = superAdmin();
    actingInAdmin($user);
    $this->get('/admin')->assertOk()->assertDontSee('ui-avatars.com')->assertSee('data:image/svg+xml;base64,', false);
});
