<?php

namespace App\Filament\Admin\Resources\Master\Items;

use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Enums\ItemType;
use App\Domain\Master\Models\Item;
use App\Filament\Admin\Resources\Master\Items\Pages\ManageItems;
use App\Filament\Admin\Resources\Master\MasterResource;
use App\Filament\Shared\Fields\MoneyInput;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ItemResource extends MasterResource
{
    protected static ?string $model = Item::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'items';

    public static function getModelLabel(): string
    {
        return __('barang/jasa');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Barang dan jasa');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Kode'))->required()->maxLength(50),
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            Select::make('category_id')->label(__('Kategori'))->required()->searchable()->preload()
                ->relationship('category', 'name', fn (Builder $query) => $query->where('is_active', true))
                ->helperText(__('Jenis barang atau jasa mengikuti kategori.')),
            Select::make('unit_id')->label(__('Satuan'))->required()->searchable()->preload()
                ->relationship('unit', 'name', fn (Builder $query) => $query->where('is_active', true)),
            MoneyInput::make('reference_price')->label(__('Harga acuan'))
                ->helperText(__('Sebelum pajak. Hanya sebagai acuan estimasi.')),
            Toggle::make('is_active')->label(__('Aktif'))->default(true),
            Textarea::make('specification')->label(__('Spesifikasi'))->rows(4)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'unit']))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('Kode'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('Nama'))->searchable()->sortable()->wrap(),
                TextColumn::make('category.name')->label(__('Kategori')),
                TextColumn::make('type')->label(__('Jenis'))->badge()->color('gray')->formatStateUsing(fn (ItemType $state): string => $state->label()),
                TextColumn::make('unit.name')->label(__('Satuan')),
                TextColumn::make('reference_price')->label(__('Harga acuan'))->alignEnd()->placeholder('-')
                    ->formatStateUsing(fn (string $state): string => Money::of($state)->format()),
                self::activeColumn(),
            ])
            ->filters([
                SelectFilter::make('category')->label(__('Kategori'))->relationship('category', 'name')->searchable()->preload(),
                SelectFilter::make('type')->label(__('Jenis'))->options(ItemType::options()),
                self::activeFilter(),
            ])
            ->recordActions([self::editAction()])
            ->emptyStateHeading(__('Belum ada barang atau jasa'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageItems::route('/')];
    }

    /** @param Item|null $record */
    protected static function persist(array $data, ?Model $record = null): Model
    {
        return app(SaveItem::class)->execute(auth()->user(), $data, $record);
    }
}
