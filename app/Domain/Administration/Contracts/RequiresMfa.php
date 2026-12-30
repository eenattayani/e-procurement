<?php

namespace App\Domain\Administration\Contracts;

use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;

interface RequiresMfa extends HasAppAuthentication, HasAppAuthenticationRecovery
{
    public function requiresMfa(): bool;

    public function hasMfaEnabled(): bool;
}
