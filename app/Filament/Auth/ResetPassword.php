<?php

namespace App\Filament\Auth;

use App\Support\Demo\DemoMode;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Password;

class ResetPassword extends BaseResetPassword
{
    public function resetPassword(): ?PasswordResetResponse
    {
        $account = Password::broker(Filament::getAuthPasswordBroker())->getUser(['email' => (string) $this->email]);

        if ($account instanceof Model && app(DemoMode::class)->protects($account)) {
            Notification::make()->danger()->title(__('Kata sandi akun demo tidak dapat diubah'))->send();

            return null;
        }

        return parent::resetPassword();
    }
}
