<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;

class ResetUserMfa extends Action
{
    public function __construct(private readonly Settings $settings) {}

    public function execute(User $actor, User $user): void
    {
        $this->authorize($actor, 'update', $user);

        if ($actor->is($user)) {
            throw new BusinessRuleException(__('Kelola 2FA akun sendiri lewat halaman profil.'));
        }

        if (! $user->hasMfaEnabled()) {
            throw new BusinessRuleException(__('Pengguna ini belum mengaktifkan 2FA.'));
        }

        $this->transact($actor, function () use ($user): void {
            $user->saveAppAuthenticationSecret(null);
            $user->saveAppAuthenticationRecoveryCodes(null);
            $user->notify(new TemplatedNotification(TemplateCode::MfaReset, [
                'waktu' => now($this->settings->timezone())->format('d/m/Y H:i'),
            ]));
        });
    }
}
