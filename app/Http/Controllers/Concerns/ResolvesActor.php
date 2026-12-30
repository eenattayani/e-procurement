<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/** Route unduhan di luar panel, dipakai akun internal maupun vendor. */
trait ResolvesActor
{
    private function actorAllowed(string $ability, Model $record): ?Authenticatable
    {
        foreach (['web', 'vendor'] as $guard) {
            $actor = Auth::guard($guard)->user();

            // Route ini di luar panel, sehingga kewajiban 2FA diperiksa ulang di sini.
            if ($actor === null || ($actor->requiresMfa() && ! $actor->hasMfaEnabled())) {
                continue;
            }

            if (Gate::forUser($actor)->allows($ability, $record)) {
                return $actor;
            }
        }

        return null;
    }
}
