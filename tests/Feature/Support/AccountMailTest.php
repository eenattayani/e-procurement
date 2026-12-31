<?php

use App\Domain\Vendor\Models\VendorUser;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Notifications\VerifyEmail;

/** Isi email akun berasal dari Laravel, sehingga terjemahannya dijaga di lang/id.json. */
it('mengirim email akun dalam bahasa Indonesia', function (string $notification, string $subject) {
    $mail = match ($notification) {
        ResetPassword::class => new ResetPassword('token'),
        VerifyEmail::class => new VerifyEmail,
    };
    $mail->url = 'https://contoh.test/tautan';
    $message = $mail->toMail(new VendorUser(['email' => 'budi@contoh.test']));
    $text = strip_tags((string) $message->render());

    expect($message->subject)->toBe($subject)->and($text)->toContain('Halo,', 'Salam,', 'abaikan email ini', 'salin alamat berikut')
        ->not->toMatch('/Hello|Regards|trouble|You are|If you|rights reserved/');
})->with([
    'reset kata sandi' => [ResetPassword::class, 'Atur ulang kata sandi'],
    'verifikasi email' => [VerifyEmail::class, 'Verifikasi alamat email'],
]);
