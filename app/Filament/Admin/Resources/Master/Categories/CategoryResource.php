<?php

namespace App\Filament\Admin\Resources\Master\Categories;

use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Enums\ItemType;
use App\Domain\Master\Models\Category;
use App\Filament\Admin\Resources\Master\Categories\Pages\ManageCategories;
use App\Filament\Admin\Resources\Master\MasterResource;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CategoryResource extends MasterResource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'categories';

    public static function getModelLabel(): string
    {
        return __('kategori');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kategori');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Kode'))->required()->maxLength(30),
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            Select::make('type')->label(__('Jenis'))->options(ItemType::options())->required(),
            Select::make('parent_id')->label(__('Kategori induk'))->searchable()->preload()
                ->relationship('parent', 'name', fn (Builder $query, ?Category $record) => $query->where('is_active', true)->when($record, fn (Builder $q) => $q->whereKeyNot($record->id))),
            Toggle::make('is_active')->label(__('Aktif'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent')->withCount('items'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('Kode'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('Nama'))->searchable()->sortable()->wrap(),
                TextColumn::make('type')->label(__('Jenis'))->badge()->color('gray')->formatStateUsing(fn (ItemType $state): string => $state->label()),
                TextColumn::make('parent.name')->label(__('Kategori induk'))->placeholder('-'),
                TextColumn::make('items_count')->label(__('Barang/jasa')),
                self::activeColumn(),
            ])
            ->filters([SelectFilter::make('type')->label(__('Jenis'))->options(ItemType::options()), self::activeFilter()])
            ->recordActions([self::editAction()])
            ->emptyStateHeading(__('Belum ada kategori'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }

    /** @param Category|null $record */
    protected static function persist(array $data, ?Model $record = null): Model
    {
        return app(SaveCategory::class)->execute(auth()->user(), $data, $record);
    }
}
