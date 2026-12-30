<?php

namespace App\Filament\Admin\Resources\Budgets;

use App\Domain\Administration\Models\Division;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Budgets\Pages\CreateBudget;
use App\Filament\Admin\Resources\Budgets\Pages\EditBudget;
use App\Filament\Admin\Resources\Budgets\Pages\ListBudgets;
use App\Filament\Admin\Resources\Budgets\Pages\ViewBudget;
use App\Filament\Admin\Resources\Budgets\RelationManagers\EntriesRelationManager;
use App\Filament\Shared\Display;
use App\Filament\Shared\Fields\MoneyInput;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BudgetResource extends Resource
{
    protected static ?string $model = Budget::class;

    protected static ?string $slug = 'budgets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Budgeting;

    protected static ?int $navigationSort = 3;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('anggaran');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Anggaran');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->scopes(['visibleTo' => [auth()->user()]]);
    }

    /** @return array<int, string> Tahun lalu sampai tahun depan, ditambah tahun yang sudah punya data */
    public static function years(): array
    {
        $year = now(app(Settings::class)->timezone())->year;
        $years = collect([$year - 1, $year, $year + 1])->merge(Budget::query()->distinct()->pluck('fiscal_year'))->unique()->sortDesc();

        return $years->mapWithKeys(fn (int $value): array => [$value => (string) $value])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                Select::make('fiscal_year')->label(__('Tahun anggaran'))->options(self::years())->default(now(app(Settings::class)->timezone())->year)->required(),
                Select::make('division_id')->label(__('Divisi'))->required()->searchable()
                    ->options(fn (?Budget $record): array => Division::query()->where(fn (Builder $q) => $q->where('is_active', true)->orWhere('id', $record?->division_id))->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('code')->label(__('Kode'))->required()->maxLength(50)->helperText(__('Unik dalam satu tahun.')),
                TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
                Select::make('category_id')->label(__('Kategori'))->searchable()->placeholder(__('Semua kategori'))
                    ->options(fn (?Budget $record): array => Category::query()->where(fn (Builder $q) => $q->where('is_active', true)->orWhere('id', $record?->category_id))->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('funding_source')->label(__('Sumber anggaran'))->required()->maxLength(100)->placeholder(__('Contoh: Opex')),
                MoneyInput::make('allocated')->label(__('Alokasi'))->required()->visibleOn('create'),
                TextInput::make('reason')->label(__('Keterangan'))->maxLength(500)->visibleOn('create')->placeholder(__('Alokasi awal')),
                Toggle::make('is_active')->label(__('Dapat dipakai PR baru'))->default(true),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Saldo'))->columns(['default' => 1, 'sm' => 2, 'lg' => 5])->schema([
                Display::moneyEntry('allocated', __('Alokasi')),
                Display::moneyEntry('reserved', __('Dicadangkan PR')),
                Display::moneyEntry('committed', __('Komitmen PO')),
                Display::moneyEntry('realized', __('Realisasi')),
                TextEntry::make('available')->label(__('Tersedia'))->weight('bold')
                    ->state(fn (Budget $record): string => $record->available()->format())
                    ->color(fn (Budget $record): string => $record->available()->isNegative() ? 'danger' : 'success'),
            ]),
            Section::make(__('Keterangan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                TextEntry::make('code')->label(__('Kode')),
                TextEntry::make('name')->label(__('Nama')),
                TextEntry::make('fiscal_year')->label(__('Tahun')),
                TextEntry::make('division.name')->label(__('Divisi')),
                TextEntry::make('category.name')->label(__('Kategori'))->placeholder(__('Semua kategori')),
                TextEntry::make('funding_source')->label(__('Sumber anggaran')),
                TextEntry::make('is_active')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Ditutup'))->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['division', 'category']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label(__('Kode'))->searchable()->sortable()->description(fn (Budget $record): string => $record->name),
                TextColumn::make('fiscal_year')->label(__('Tahun'))->sortable(),
                TextColumn::make('division.name')->label(__('Divisi')),
                TextColumn::make('category.name')->label(__('Kategori'))->placeholder(__('Semua')),
                Display::moneyColumn('allocated', __('Alokasi'))->sortable(),
                Display::moneyColumn('reserved', __('Dicadangkan')),
                Display::moneyColumn('committed', __('Komitmen')),
                Display::moneyColumn('realized', __('Realisasi')),
                TextColumn::make('available')->label(__('Tersedia'))->alignEnd()
                    ->state(fn (Budget $record): string => $record->available()->format())
                    ->color(fn (Budget $record): ?string => $record->available()->isNegative() ? 'danger' : null),
                TextColumn::make('is_active')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Ditutup'))->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('fiscal_year')->label(__('Tahun'))->options(self::years()),
                SelectFilter::make('division_id')->label(__('Divisi'))->relationship('division', 'name')->searchable()->preload(),
                SelectFilter::make('category_id')->label(__('Kategori'))->relationship('category', 'name')->searchable()->preload(),
                TernaryFilter::make('is_active')->label(__('Aktif')),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada anggaran'))
            ->emptyStateDescription(__('Finance membuat anggaran di sini atau mengalokasikannya dari rencana pengadaan.'));
    }

    public static function getRelations(): array
    {
        return [EntriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBudgets::route('/'), 'create' => CreateBudget::route('/create'),
            'view' => ViewBudget::route('/{record}'), 'edit' => EditBudget::route('/{record}/edit'),
        ];
    }
}
