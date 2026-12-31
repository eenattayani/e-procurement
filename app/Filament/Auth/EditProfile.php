<?php

namespace App\Filament\Auth;

use App\Domain\Administration\Actions\ChangeOwnPassword;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Demo\DemoMode;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/** Pengguna mengelola kata sandi dan 2FA. Nama dan email diubah administrator. */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent()->disabled()->dehydrated(false),
            $this->getEmailFormComponent()->disabled()->dehydrated(false),
            ...($this->isProtected() ? [] : [$this->getPasswordFormComponent(), $this->getPasswordConfirmationFormComponent(), $this->getCurrentPasswordFormComponent()]),
        ]);
    }

    public function getSubheading(): ?string
    {
        return $this->isProtected() ? __('Kata sandi dan 2FA akun demo tidak dapat diubah karena dipakai bersama.') : null;
    }

    public function getMultiFactorAuthenticationContentComponent(): ?Component
    {
        return $this->isProtected() ? null : parent::getMultiFactorAuthenticationContentComponent();
    }

    /** @return array<Action|ActionGroup> */
    protected function getFormActions(): array
    {
        return $this->isProtected() ? [] : parent::getFormActions();
    }

    private function isProtected(): bool
    {
        return app(DemoMode::class)->protects($this->getUser());
    }

    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        if (($record instanceof User || $record instanceof VendorUser) && filled($data['password'] ?? null)) {
            app(ChangeOwnPassword::class)->execute($record, $data['password']);
        }

        return $record;
    }
}
