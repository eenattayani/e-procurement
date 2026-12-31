<?php

namespace App\Domain\Administration\Concerns;

use App\Support\Audit\Audit;
use App\Support\Demo\DemoMode;
use SensitiveParameter;

/** Penyimpanan 2FA TOTP. Secret dan kode pemulihan terenkripsi, dan perubahannya diaudit tanpa isi. */
trait InteractsWithMfa
{
    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        if ($secret !== null) {
            app(DemoMode::class)->ensureCredentialsMayChange($this);
        }

        $this->forceFill(['app_authentication_secret' => $secret])->save();

        Audit::record($secret === null ? 'mfa.disabled' : 'mfa.enabled', $this);
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /** @return array<string>|null */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /** @param array<string>|null $codes */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->forceFill(['app_authentication_recovery_codes' => $codes])->save();

        Audit::record('mfa.recovery_codes_changed', $this);
    }

    public function hasMfaEnabled(): bool
    {
        return filled($this->app_authentication_secret);
    }
}
