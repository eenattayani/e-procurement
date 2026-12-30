<?php

namespace App\Filament\Shared\Vendors\RelationManagers;

use App\Domain\Vendor\Actions\DeleteVendorContact;
use App\Domain\Vendor\Actions\SaveVendorContact;
use App\Domain\Vendor\Models\VendorContact;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ContactsRelationManager extends VendorRelationManager
{
    protected static string $relationship = 'contacts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Kontak');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            TextInput::make('position')->label(__('Jabatan'))->maxLength(100),
            TextInput::make('email')->label(__('Email'))->email()->maxLength(255)->helperText(__('Isi email atau telepon.')),
            TextInput::make('phone')->label(__('Telepon'))->tel()->maxLength(30),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('kontak'))
            ->columns([
                TextColumn::make('name')->label(__('Nama')),
                TextColumn::make('position')->label(__('Jabatan'))->placeholder('-'),
                TextColumn::make('email')->label(__('Email'))->placeholder('-'),
                TextColumn::make('phone')->label(__('Telepon'))->placeholder('-'),
            ])
            ->headerActions([
                CreateAction::make()->createAnother(false)->visible(fn (): bool => $this->canChange())
                    ->using(fn (array $data): Model => self::runInModal(fn (): Model => app(SaveVendorContact::class)->execute($this->actor(), $this->vendor(), $data))),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => $this->canChange())
                    ->using(fn (VendorContact $record, array $data): Model => self::runInModal(fn (): Model => app(SaveVendorContact::class)->execute($this->actor(), $this->vendor(), $data, $record))),
                DeleteAction::make()->visible(fn (): bool => $this->canChange())
                    ->using(function (VendorContact $record): bool {
                        self::runInModal(fn () => app(DeleteVendorContact::class)->execute($this->actor(), $record));

                        return true;
                    }),
            ])
            ->emptyStateHeading(__('Belum ada kontak'));
    }
}
