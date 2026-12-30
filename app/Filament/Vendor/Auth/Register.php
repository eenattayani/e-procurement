<?php

namespace App\Filament\Vendor\Auth;

use App\Domain\Vendor\Actions\RegisterVendor;
use App\Filament\Concerns\RunsActions;
use App\Support\Settings\Settings;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

class Register extends BaseRegister
{
    use RunsActions;

    public function mount(): void
    {
        abort_unless(app(Settings::class)->boolean('vendor.registration_open'), 404);

        parent::mount();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('company_name')->label(__('Nama perusahaan'))->required()->maxLength(255)->autofocus(),
            TextInput::make('name')->label(__('Nama Anda'))->required()->maxLength(150),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
        ]);
    }

    public function getHeading(): string|Htmlable|null
    {
        return __('Daftar sebagai vendor');
    }

    /** Kata sandi dikirim apa adanya agar kekuatannya diperiksa Action. Model yang melakukan hash. */
    protected function getPasswordFormComponent(): Component
    {
        /** @var TextInput $component */
        $component = parent::getPasswordFormComponent();

        return $component->dehydrateStateUsing(fn (#[SensitiveParameter] ?string $state): ?string => $state);
    }

    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        return self::runAction(fn (): Model => app(RegisterVendor::class)->execute($data));
    }
}
