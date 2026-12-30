<?php

namespace App\Filament\Admin\Resources\Master\Units;

use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Master\Models\Unit;
use App\Filament\Admin\Resources\Master\MasterResource;
use App\Filament\Admin\Resources\Master\Units\Pages\ManageUnits;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class UnitResource extends MasterResource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'units';

    public static function getModelLabel(): string
    {
        return __('satuan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Satuan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Kode'))->required()->maxLength(20),
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            TextInput::make('decimal_places')->label(__('Angka desimal'))->integer()->minValue(0)->maxValue(4)->default(0)->required()
                ->helperText(__('0 untuk satuan utuh seperti unit, 2 untuk kilogram.')),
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
                TextColumn::make('decimal_places')->label(__('Angka desimal')),
                self::activeColumn(),
            ])
            ->filters([self::activeFilter()])
            ->recordActions([self::editAction()])
            ->emptyStateHeading(__('Belum ada satuan'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageUnits::route('/')];
    }

    /** @param Unit|null $record */
    protected static function persist(array $data, ?Model $record = null): Model
    {
        return app(SaveUnit::class)->execute(auth()->user(), $data, $record);
    }
}
