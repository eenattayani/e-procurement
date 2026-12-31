<?php

namespace App\Filament\Auth;

use App\Domain\Administration\Contracts\RequiresMfa;
use App\Support\Demo\DemoMode;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** Pengganti middleware bawaan Filament agar kewajiban 2FA dapat ditentukan per peran. */
class EnsureRequiredMfaIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        // Akun demo dipakai bersama, sehingga 2FA satu pengunjung akan mengunci pengunjung lain.
        if ($user instanceof RequiresMfa && $user->requiresMfa() && ! $user->hasMfaEnabled() && ! app(DemoMode::class)->protects($user)) {
            return redirect()->guest((string) Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
        }

        return $next($request);
    }
}
