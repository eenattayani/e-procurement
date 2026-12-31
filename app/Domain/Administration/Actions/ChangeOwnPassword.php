<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Demo\DemoMode;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Str;
use SensitiveParameter;

class ChangeOwnPassword extends Action
{
    public function __construct(private readonly Settings $settings, private readonly DemoMode $demo) {}

    /** Kata sandi lama dan aturan kekuatan sudah divalidasi formulir. Nilai boleh sudah di-hash. */
    public function execute(User|VendorUser $account, #[SensitiveParameter] string $password): void
    {
        $this->demo->ensureCredentialsMayChange($account);

        $this->transact($account, function () use ($account, $password): void {
            $account->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

            Audit::record('password.changed', $account);

            $account->notify(new TemplatedNotification(TemplateCode::PasswordChanged, [
                'waktu' => now($this->settings->timezone())->format('d/m/Y H:i'),
            ]));
        });
    }
}
