<?php

namespace App\Filament\Auth;

use App\Domain\Administration\Contracts\RequiresMfa;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** Pengganti middleware bawaan Filament agar kewajiban 2FA dapat ditentukan per peran. */
class EnsureRequiredMfaIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        if ($user instanceof RequiresMfa && $user->requiresMfa() && ! $user->hasMfaEnabled()) {
            return redirect()->guest((string) Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
        }

        return $next($request);
    }
}
