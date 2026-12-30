<?php

namespace App\Filament\Admin\Resources\Master\VendorDocumentTypes;

use App\Domain\Vendor\Actions\SaveVendorDocumentType;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Filament\Admin\Resources\Master\MasterResource;
use App\Filament\Admin\Resources\Master\VendorDocumentTypes\Pages\ManageVendorDocumentTypes;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VendorDocumentTypeResource extends MasterResource
{
    protected static ?string $model = VendorDocumentType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'vendor-document-types';

    public static function getModelLabel(): string
    {
        return __('jenis dokumen vendor');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Jenis dokumen vendor');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Kode'))->required()->maxLength(30),
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            Toggle::make('is_required')->label(__('Wajib'))
                ->helperText(__('Vendor tanpa dokumen ini yang sah tidak dapat diundang atau menerima PO, termasuk vendor yang sudah aktif.')),
            Toggle::make('has_expiry')->label(__('Memiliki masa berlaku')),
            Toggle::make('is_active')->label(__('Aktif'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('Kode'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('Nama'))->searchable()->sortable()->wrap(),
                IconColumn::make('is_required')->label(__('Wajib'))->boolean(),
                IconColumn::make('has_expiry')->label(__('Masa berlaku'))->boolean(),
                self::activeColumn(),
            ])
            ->filters([self::activeFilter()])
            ->recordActions([self::editAction()])
            ->emptyStateHeading(__('Belum ada jenis dokumen'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageVendorDocumentTypes::route('/')];
    }

    /** @param VendorDocumentType|null $record */
    protected static function persist(array $data, ?Model $record = null): Model
    {
        return app(SaveVendorDocumentType::class)->execute(auth()->user(), $data, $record);
    }
}
