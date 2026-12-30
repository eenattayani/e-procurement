<?php

use App\Domain\Administration\Enums\LoginResult;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\LoginLog;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Support\Audit\AuditEntry;
use App\Support\Templates\TemplatedNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Cache::flush();
    Filament::setCurrentPanel('admin');
});

function attemptLogin(string $email, string $password = 'KataSandi12345')
{
    return livewire(Login::class)->fillForm(['email' => $email, 'password' => $password])->call('authenticate');
}

it('masuk dan mencatat log', function () {
    $user = User::factory()->create(['email' => 'Budi@Contoh.test']);

    attemptLogin('budi@contoh.test')->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user, 'web');
    expect(LoginLog::query()->sole()->result)->toBe(LoginResult::Success)
        ->and($user->refresh()->last_login_at)->not->toBeNull();
});

it('menolak kata sandi salah tanpa mencatat isinya', function () {
    $user = User::factory()->create();

    attemptLogin($user->email, 'SalahSekali999')->assertHasFormErrors(['email']);

    $this->assertGuest('web');
    $log = LoginLog::query()->sole();
    expect($log->result)->toBe(LoginResult::Failed)->and(json_encode($log->toArray()))->not->toContain('SalahSekali999');
});

it('menolak akun nonaktif dan akun vendor di panel internal', function () {
    attemptLogin(User::factory()->inactive()->create()->email)->assertHasFormErrors(['email']);
    attemptLogin(VendorUser::factory()->create()->email)->assertHasFormErrors(['email']);
    $this->assertGuest('web');
});

it('mengunci akun setelah batas percobaan walau kata sandi berikutnya benar', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        attemptLogin($user->email, 'SalahSekali999');
    }

    attemptLogin($user->email)->assertHasFormErrors(['email']);
    $this->assertGuest('web');
    expect(LoginLog::query()->where('result', LoginResult::Locked)->count())->toBe(1);

    $this->travel(16)->minutes();
    attemptLogin($user->email);
    $this->assertAuthenticatedAs($user, 'web');
});

it('meminta kode 2FA sebelum masuk', function () {
    $user = internalUser(RoleName::Finance);

    $login = attemptLogin($user->email);
    $this->assertGuest('web');

    $provider = array_key_first(Filament::getMultiFactorAuthenticationProviders());
    $login->set("data.multiFactor.{$provider}.code", '000000')->call('authenticate');
    $this->assertGuest('web');

    $login->set("data.multiFactor.{$provider}.code", app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP'))->call('authenticate');
    $this->assertAuthenticatedAs($user, 'web');
});

it('mengubah kata sandi sendiri, mengaudit, dan memberi tahu pemilik akun', function () {
    Notification::fake();
    $user = actingInAdmin(internalUser(RoleName::Requester));

    livewire(EditProfile::class)
        ->fillForm(['password' => 'SandiBaru12345', 'passwordConfirmation' => 'SandiBaru12345', 'currentPassword' => 'KataSandi12345'])
        ->call('save')->assertHasNoFormErrors();

    expect(Hash::check('SandiBaru12345', $user->refresh()->password))->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'password.changed')->count())->toBe(1);
    Notification::assertSentTo($user, TemplatedNotification::class);
});

it('menolak kata sandi lemah atau kata sandi lama yang salah', function (array $input, string $field) {
    actingInAdmin(internalUser(RoleName::Requester));
    livewire(EditProfile::class)->fillForm($input)->call('save')->assertHasFormErrors([$field]);
})->with([
    'lemah' => [['password' => 'pendek', 'passwordConfirmation' => 'pendek', 'currentPassword' => 'KataSandi12345'], 'password'],
    'lama salah' => [['password' => 'SandiBaru12345', 'passwordConfirmation' => 'SandiBaru12345', 'currentPassword' => 'Keliru'], 'currentPassword'],
]);
