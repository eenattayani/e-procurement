<?php

namespace App\Filament\Admin\Resources\Divisions;

use App\Domain\Administration\Models\Division;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Divisions\Pages\CreateDivision;
use App\Filament\Admin\Resources\Divisions\Pages\EditDivision;
use App\Filament\Admin\Resources\Divisions\Pages\ListDivisions;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class DivisionResource extends Resource
{
    protected static ?string $model = Division::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Organization;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('divisi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Divisi');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('code')->label(__('Kode'))->required()->maxLength(20)->helperText(__('Huruf, angka, dan tanda hubung.')),
                TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
                Select::make('head_user_id')->label(__('Kepala divisi'))
                    ->relationship('head', 'name', fn (Builder $query) => $query->where('is_active', true))
                    ->searchable()->preload()
                    ->helperText(__('Menjadi penyetuju pertama permintaan dari divisi ini.')),
                Toggle::make('is_active')->label(__('Aktif'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('head')->withCount('users'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('Kode'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('Nama'))->searchable()->sortable(),
                TextColumn::make('head.name')->label(__('Kepala divisi'))->placeholder(__('Belum ditentukan')),
                TextColumn::make('users_count')->label(__('Pengguna')),
                TextColumn::make('is_active')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Nonaktif'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([TernaryFilter::make('is_active')->label(__('Aktif'))])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading(__('Belum ada divisi'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDivisions::route('/'),
            'create' => CreateDivision::route('/create'),
            'edit' => EditDivision::route('/{record}/edit'),
        ];
    }
}
