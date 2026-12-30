<?php

namespace App\Domain\Administration;

use App\Support\Settings\Settings;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Membatasi tebakan kata sandi per akun dan alamat IP, ditambah batas lebih longgar per akun
 * dari semua IP agar penyerang tidak mudah mengunci akun orang lain.
 */
class LoginThrottle
{
    private const int ACCOUNT_WIDE_FACTOR = 5;

    public function __construct(private readonly Settings $settings) {}

    public function isLocked(string $guard, string $email, ?string $ip): bool
    {
        $max = $this->settings->integer('security.login_max_attempts');

        return RateLimiter::tooManyAttempts($this->key($guard, $email, $ip), $max)
            || RateLimiter::tooManyAttempts($this->key($guard, $email), $max * self::ACCOUNT_WIDE_FACTOR);
    }

    public function minutesRemaining(string $guard, string $email, ?string $ip): int
    {
        $seconds = max(
            RateLimiter::availableIn($this->key($guard, $email, $ip)),
            RateLimiter::availableIn($this->key($guard, $email)),
        );

        return max(1, intdiv($seconds + 59, 60));
    }

    public function recordFailure(string $guard, string $email, ?string $ip): void
    {
        $decay = $this->settings->integer('security.login_lockout_minutes') * 60;

        RateLimiter::hit($this->key($guard, $email, $ip), $decay);
        RateLimiter::hit($this->key($guard, $email), $decay);
    }

    public function clear(string $guard, string $email, ?string $ip): void
    {
        RateLimiter::clear($this->key($guard, $email, $ip));
        RateLimiter::clear($this->key($guard, $email));
    }

    private function key(string $guard, string $email, ?string $ip = null): string
    {
        return 'login:'.$guard.':'.hash('sha256', Str::lower(trim($email)).'|'.$ip);
    }
}
