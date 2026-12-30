<?php

namespace App\Filament\Auth;

use App\Domain\Administration\Listeners\RecordAuthentication;
use App\Domain\Administration\LoginThrottle;
use App\Support\Settings\Settings;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $throttle = app(LoginThrottle::class);
        $guard = Filament::getAuthGuard();
        $email = is_string($this->data['email'] ?? null) ? $this->data['email'] : '';

        if ($throttle->isLocked($guard, $email, request()->ip())) {
            app(RecordAuthentication::class)->locked($guard, $email);

            throw ValidationException::withMessages(['data.email' => __('Terlalu banyak percobaan masuk. Coba lagi dalam :minutes menit.', [
                'minutes' => $throttle->minutesRemaining($guard, $email, request()->ip()),
            ])]);
        }

        return parent::authenticate();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return Filament::getCurrentPanel()?->getId() === 'vendor' && ! app(Settings::class)->boolean('vendor.registration_open') && blank($this->userUndertakingMultiFactorAuthentication)
            ? null
            : parent::getSubheading();
    }

    /**
     * Batas bawaan lima kali per menit per IP akan mengunci satu kantor yang berbagi IP.
     * Batas per akun ditangani LoginThrottle, sedangkan batas per IP dilonggarkan di sini.
     *
     * @param  int  $maxAttempts
     * @param  int  $decaySeconds
     * @param  string|null  $method
     * @param  string|null  $component
     */
    protected function rateLimit($maxAttempts, $decaySeconds = 60, $method = null, $component = null): void
    {
        parent::rateLimit(60, $decaySeconds, $method ?? 'authenticate', $component);
    }
}
