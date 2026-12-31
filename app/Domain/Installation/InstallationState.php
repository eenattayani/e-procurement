<?php

namespace App\Domain\Installation;

use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Installation\Models\Installation;
use App\Support\Version;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Satu-satunya jawaban apakah aplikasi sudah dipasang dan siapa yang boleh menjalankan wizard. */
class InstallationState
{
    public const int MIN_CODE_LENGTH = 16;

    private const int MAX_ATTEMPTS = 5;

    private const int LOCKOUT_SECONDS = 900;

    /** Akun yang sudah ada juga berarti terpasang, sehingga instalasi lama tidak pernah menampilkan wizard. */
    public function isInstalled(): bool
    {
        return User::query()->exists() || Installation::query()->exists();
    }

    /** Data referensi dibuat oleh `php artisan migrate --seed`. */
    public function hasReferenceData(): bool
    {
        return Role::query()->exists();
    }

    public function hasCode(): bool
    {
        return mb_strlen((string) config('installation.token')) >= self::MIN_CODE_LENGTH;
    }

    /** @throws ValidationException */
    public function verifyCode(#[SensitiveParameter] mixed $code, ?string $ip): void
    {
        $key = 'install:'.$ip;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['code' => __('Terlalu banyak percobaan. Coba lagi dalam :minutes menit.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }

        if (! $this->hasCode() || ! is_string($code) || ! hash_equals((string) config('installation.token'), trim($code))) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);

            throw ValidationException::withMessages(['code' => __('Kode instalasi salah.')]);
        }

        RateLimiter::clear($key);
    }

    /** Dipanggil di dalam transaksi pembuatan admin pertama. */
    public function lock(): void
    {
        if (Installation::query()->doesntExist()) {
            (new Installation)->forceFill(['version' => Version::CURRENT, 'completed_at' => now()])->save();
        }
    }
}
