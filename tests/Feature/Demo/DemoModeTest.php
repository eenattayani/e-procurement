<?php

use App\Domain\Administration\Actions\ChangeOwnPassword;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\ResetPassword;
use App\Support\Demo\DemoMode;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\MailSettings;
use App\Support\Settings\UpdateSettings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->account = User::factory()->create(['email' => 'manager@demo.test', 'password' => 'KataSandi12345']);
    $this->account->assignRole('procurement_manager');
});

it('menampilkan banner hanya di mode demo', function () {
    $pages = ['/', '/admin/login', '/vendor/login'];

    foreach ($pages as $page) {
        $this->get($page)->assertOk()->assertDontSee('Data Demo');
    }

    config(['demo.enabled' => true]);

    foreach ($pages as $page) {
        $this->get($page)->assertOk()->assertSee('Data Demo')->assertSee('02.00 WIB');
    }

    actingInAdmin($this->account);
    $this->get('/admin')->assertOk()->assertSee('Data Demo');
});

it('mengunci kata sandi dan 2FA akun demo', function () {
    config(['demo.enabled' => true]);
    $vendor = VendorUser::factory()->create(['email' => 'vendor01@demo.test']);
    $change = app(ChangeOwnPassword::class);

    expect(fn () => $change->execute($this->account, 'SandiBaru12345'))->toThrow(BusinessRuleException::class, 'akun demo')
        ->and(fn () => $change->execute($vendor, 'SandiBaru12345'))->toThrow(BusinessRuleException::class)
        ->and(fn () => $this->account->saveAppAuthenticationSecret('RAHASIA'))->toThrow(BusinessRuleException::class)
        ->and(Hash::check('KataSandi12345', $this->account->refresh()->password))->toBeTrue();

    actingInAdmin($this->account);
    livewire(EditProfile::class)->assertSee('tidak dapat diubah')->assertFormFieldDoesNotExist('password')->assertDontSee('autentikator');

    // Akun yang dibuat pengunjung sendiri, dan instalasi biasa, tidak dibatasi.
    $own = User::factory()->create(['email' => 'pengunjung@contoh.test']);
    $change->execute($own, 'SandiBaru12345');
    config(['demo.enabled' => false]);
    $change->execute($this->account, 'SandiBaru12345');
    expect(Hash::check('SandiBaru12345', $own->refresh()->password))->toBeTrue()->and(Hash::check('SandiBaru12345', $this->account->refresh()->password))->toBeTrue();
});

it('menolak reset kata sandi akun demo walau tokennya sah', function (bool $enabled) {
    config(['demo.enabled' => $enabled]);
    filament()->setCurrentPanel('admin');
    livewire(ResetPassword::class, ['email' => $this->account->email, 'token' => Password::broker('users')->createToken($this->account)])
        ->fillForm(['password' => 'SandiBaru12345', 'passwordConfirmation' => 'SandiBaru12345'])->call('resetPassword');

    expect(Hash::check('SandiBaru12345', $this->account->refresh()->password))->toBe(! $enabled);
})->with([true, false]);

it('tidak memaksa akun demo memasang 2FA', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['security.mfa_required_roles' => ['procurement_manager']]);
    $this->actingAs($this->account, 'web');
    $this->get('/admin')->assertRedirect();
    config(['demo.enabled' => true]);
    $this->get('/admin')->assertOk();
});

it('mematikan email keluar walau SMTP diatur', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['mail.host' => 'smtp.contoh.test']);
    config(['mail.default' => 'smtp', 'demo.enabled' => true]);
    app(MailSettings::class)->apply();
    expect(config('mail.default'))->toBe('array');

    config(['demo.enabled' => false, 'mail.apply_settings_in_tests' => true]);
    app(MailSettings::class)->apply();
    expect(config('mail.default'))->toBe('smtp');
});

it('menolak reset di luar instalasi peragaan', function () {
    $this->artisan('demo:reset --force')->expectsOutputToContain('DEMO_MODE mati')->assertFailed();

    // Mode demo menyala tanpa sengaja pada database klien.
    config(['demo.enabled' => true, 'demo.password' => 'KataSandi12345']);
    $this->artisan('demo:reset --force')->expectsOutputToContain('tidak dibuat DemoSeeder')->assertFailed();

    app(DemoMode::class)->mark();
    config(['demo.password' => 'lemah']);
    $this->artisan('demo:reset --force')->expectsOutputToContain('DEMO_PASSWORD')->assertFailed();

    config(['demo.password' => 'KataSandi12345']);
    $this->artisan('demo:reset')->expectsConfirmation('Semua data dan berkas di instalasi ini akan dihapus. Lanjutkan?', 'no')->assertFailed();
    expect(User::query()->count())->toBe(1)->and(app()->isDownForMaintenance())->toBeFalse();
});

it('menjadwalkan reset harian hanya di mode demo', function () {
    $event = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains((string) $event->command, 'demo:reset'));

    expect($event->expression)->toBe('0 19 * * *')->and($event->evenInMaintenanceMode)->toBeTrue()->and($event->filtersPass(app()))->toBeFalse();
    config(['demo.enabled' => true]);
    expect($event->filtersPass(app()))->toBeTrue();
});
