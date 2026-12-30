<?php

namespace App\Filament\Auth;

use App\Domain\Administration\Actions\ChangeOwnPassword;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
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
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        if (($record instanceof User || $record instanceof VendorUser) && filled($data['password'] ?? null)) {
            app(ChangeOwnPassword::class)->execute($record, $data['password']);
        }

        return $record;
    }
}
