<?php

use App\Domain\Vendor\Actions\RegisterVendor;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Vendor\Auth\Register;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

const REGISTRATION = ['company_name' => 'PT Baru', 'name' => 'Rina', 'email' => 'Rina@Baru.test', 'password' => 'KataSandi12345'];

beforeEach(fn () => Notification::fake());

it('mendaftar lewat halaman publik lalu wajib memverifikasi email', function () {
    Filament::setCurrentPanel('vendor');
    livewire(Register::class)->fillForm([...REGISTRATION, 'passwordConfirmation' => 'KataSandi12345'])->call('register')->assertHasNoFormErrors();

    $account = VendorUser::query()->sole();
    expect($account->email)->toBe('rina@baru.test')->and($account->role)->toBe(VendorUserRole::Owner)->and($account->hasVerifiedEmail())->toBeFalse()
        ->and(Hash::check('KataSandi12345', $account->password))->toBeTrue()
        ->and($account->vendor->status)->toBe(VendorStatus::Registered)->and($account->vendor->number)->toStartWith('VDR/')
        ->and($account->vendor->contacts()->count())->toBe(1);

    $this->get('/vendor/company')->assertRedirectContains('email-verification');

    $url = null;
    Notification::assertSentTo($account, VerifyEmail::class, function (VerifyEmail $mail) use (&$url) {
        $url = $mail->url;

        return true;
    });
    $this->get($url.'x')->assertForbidden();
    expect($account->refresh()->hasVerifiedEmail())->toBeFalse();

    $this->get($url)->assertRedirect();
    expect($account->refresh()->hasVerifiedEmail())->toBeTrue();
    $this->get('/vendor/company')->assertOk()->assertSee('PT Baru')->assertSee('Lengkapi pendaftaran');
});

it('menolak email ganda dan kata sandi lemah', function (array $data) {
    app(RegisterVendor::class)->execute(REGISTRATION);
    expect(fn () => app(RegisterVendor::class)->execute([...REGISTRATION, ...$data]))->toThrow(ValidationException::class);
    expect(Vendor::query()->count())->toBe(1);
})->with(['email ganda' => [['email' => 'RINA@baru.test']], 'kata sandi lemah' => [['email' => 'b@baru.test', 'password' => 'lemah']]]);

it('dapat ditutup dari pengaturan', function () {
    $this->get('/vendor/register')->assertOk();
    $this->get('/vendor/login')->assertSee('/vendor/register');
    $this->get('/')->assertSee('/vendor/register');

    app(UpdateSettings::class)->execute(superAdmin(), ['vendor.registration_open' => false]);
    $this->get('/vendor/register')->assertNotFound();
    $this->get('/vendor/login')->assertDontSee('/vendor/register');
    $this->get('/')->assertDontSee('/vendor/register');
    expect(fn () => app(RegisterVendor::class)->execute(REGISTRATION))->toThrow(BusinessRuleException::class, 'ditutup');
});

it('tidak menerima status atau peran dari pengirim', function () {
    $account = app(RegisterVendor::class)->execute([...REGISTRATION, 'status' => 'active', 'is_avl' => true, 'vendor_id' => 99]);
    expect($account->vendor->status)->toBe(VendorStatus::Registered)->and($account->vendor->is_avl)->toBeFalse();
});
