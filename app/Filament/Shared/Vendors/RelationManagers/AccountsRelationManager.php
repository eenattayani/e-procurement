<?php

namespace App\Filament\Shared\Vendors\RelationManagers;

use App\Domain\Vendor\Actions\SaveVendorUser;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\VendorUser;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AccountsRelationManager extends VendorRelationManager
{
    protected static string $relationship = 'users';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Akun portal');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(255)->disabledOn('edit')
                ->helperText(__('Undangan untuk membuat kata sandi dikirim ke email ini. Email tidak dapat diubah.')),
            Select::make('role')->label(__('Peran'))->options(VendorUserRole::options())->default(VendorUserRole::Staff->value)->required()
                ->helperText(__('Pengelola dapat mengubah data perusahaan dan akun. Staf hanya melihat.')),
            Toggle::make('is_active')->label(__('Aktif'))->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('akun'))
            ->columns([
                TextColumn::make('name')->label(__('Nama')),
                TextColumn::make('email')->label(__('Email')),
                TextColumn::make('role')->label(__('Peran'))->badge()->color('gray')->formatStateUsing(fn (VendorUserRole $state): string => $state->label()),
                TextColumn::make('email_verified_at')->label(__('Email terverifikasi'))->dateTime('d/m/Y')->placeholder(__('Belum')),
                TextColumn::make('last_login_at')->label(__('Login terakhir'))->dateTime('d/m/Y H:i')->placeholder('-'),
                TextColumn::make('is_active')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Nonaktif'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->headerActions([
                CreateAction::make()->createAnother(false)
                    ->using(fn (array $data): Model => self::runInModal(fn (): Model => app(SaveVendorUser::class)->execute($this->actor(), $this->vendor(), $data))),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(fn (VendorUser $record, array $data): Model => self::runInModal(fn (): Model => app(SaveVendorUser::class)->execute($this->actor(), $this->vendor(), $data, $record))),
            ])
            ->emptyStateHeading(__('Belum ada akun portal'));
    }
}
