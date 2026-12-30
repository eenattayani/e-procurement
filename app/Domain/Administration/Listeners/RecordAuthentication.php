<?php

namespace App\Domain\Administration\Listeners;

use App\Domain\Administration\Enums\LoginResult;
use App\Domain\Administration\LoginThrottle;
use App\Domain\Administration\Models\LoginLog;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;

class RecordAuthentication
{
    public function __construct(private readonly LoginThrottle $throttle) {}

    public function login(Login $event): void
    {
        if (! $event->user instanceof User && ! $event->user instanceof VendorUser) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->throttle->clear($event->guard, $event->user->email, request()->ip());
        $this->write($event->guard, $event->user->email, LoginResult::Success, $event->user);
    }

    public function failed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');

        $this->throttle->recordFailure($event->guard, $email, request()->ip());
        $this->write($event->guard, $email, LoginResult::Failed, $event->user);
    }

    public function logout(Logout $event): void
    {
        if ($event->user instanceof User || $event->user instanceof VendorUser) {
            $this->write($event->guard, $event->user->email, LoginResult::Logout, $event->user);
        }
    }

    public function passwordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User || $event->user instanceof VendorUser) {
            Audit::record('password.reset', $event->user);
        }

        // Tautan reset hanya dikirim ke email tersebut, sehingga pemakaiannya membuktikan kepemilikan.
        if ($event->user instanceof VendorUser && ! $event->user->hasVerifiedEmail()) {
            $event->user->markEmailAsVerified();
            Audit::record('email.verified', $event->user);
        }
    }

    public function verified(Verified $event): void
    {
        if ($event->user instanceof VendorUser) {
            Audit::record('email.verified', $event->user);
        }
    }

    public function locked(string $guard, string $email): void
    {
        $this->write($guard, $email, LoginResult::Locked);
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Failed::class => 'failed',
            Logout::class => 'logout',
            PasswordReset::class => 'passwordReset',
            Verified::class => 'verified',
        ];
    }

    private function write(string $guard, string $email, LoginResult $result, mixed $user = null): void
    {
        $log = new LoginLog([
            'guard' => $guard,
            'email' => Str::limit(Str::lower(trim($email)), 250, ''),
            'result' => $result,
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 490),
            'occurred_at' => now(),
        ]);

        if ($user instanceof User || $user instanceof VendorUser) {
            $log->authenticatable()->associate($user);
        }

        $log->save();
    }
}
