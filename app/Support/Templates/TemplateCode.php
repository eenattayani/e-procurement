<?php

namespace App\Support\Templates;

enum TemplateCode: string
{
    case AccountCreated = 'account_created';
    case PasswordChanged = 'password_changed';
    case MfaReset = 'mfa_reset';

    public function label(): string
    {
        return match ($this) {
            self::AccountCreated => __('Akun baru dibuat'),
            self::PasswordChanged => __('Kata sandi diubah'),
            self::MfaReset => __('2FA direset admin'),
        };
    }

    /** @return array<string, string> Placeholder yang diizinkan dan penjelasannya. */
    public function placeholders(): array
    {
        $common = [
            'nama' => __('Nama penerima'),
            'nama_produk' => __('Nama produk'),
            'nama_perusahaan' => __('Nama perusahaan'),
        ];

        return $common + match ($this) {
            self::AccountCreated => ['email' => __('Email untuk masuk')],
            self::PasswordChanged, self::MfaReset => ['waktu' => __('Waktu kejadian')],
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::AccountCreated => 'Akun {{ nama_produk }} Anda',
            self::PasswordChanged => 'Kata sandi {{ nama_produk }} Anda diubah',
            self::MfaReset => '2FA akun {{ nama_produk }} Anda direset',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::AccountCreated => "Halo {{ nama }},\n\nAkun Anda di {{ nama_produk }} {{ nama_perusahaan }} sudah dibuat. Masuk dengan email {{ email }}.\n\nBuat kata sandi lewat tombol di bawah. Tautan berlaku 60 menit. Bila sudah lewat, gunakan \"Lupa kata sandi\" di halaman masuk.",
            self::PasswordChanged => "Halo {{ nama }},\n\nKata sandi akun Anda diubah pada {{ waktu }}. Bila bukan Anda yang melakukannya, segera hubungi administrator.",
            self::MfaReset => "Halo {{ nama }},\n\nAdministrator mereset autentikasi dua langkah akun Anda pada {{ waktu }}. Aktifkan kembali saat Anda masuk. Bila Anda tidak memintanya, segera hubungi administrator.",
        };
    }

    /** Pesan yang memuat tautan rahasia hanya dikirim lewat email. */
    public function storesInDatabase(): bool
    {
        return $this !== self::AccountCreated;
    }
}
