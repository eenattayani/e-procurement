<?php

namespace App\Filament\Admin\Resources\Master\Taxes;

use App\Domain\Master\Actions\SaveTax;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\Tax;
use App\Filament\Admin\Resources\Master\MasterResource;
use App\Filament\Admin\Resources\Master\Taxes\Pages\ManageTaxes;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TaxResource extends MasterResource
{
    protected static ?string $model = Tax::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'taxes';

    public static function getModelLabel(): string
    {
        return __('pajak');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pajak');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Kode'))->required()->maxLength(30),
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            Select::make('kind')->label(__('Jenis'))->options(TaxKind::options())->required()
                ->helperText(__('Penambah menambah total, misalnya PPN. Pemotong mengurangi pembayaran, misalnya PPh.')),
            TextInput::make('rate')->label(__('Tarif'))->numeric()->suffix('%')->minValue(0)->maxValue(100)->required()
                ->helperText(__('Pastikan tarif sudah dikonfirmasi Finance.')),
            TextInput::make('base_numerator')->label(__('Pembilang faktor DPP'))->integer()->minValue(1)->default(1)->required()
                ->helperText(__('Faktor 1/1 berarti pajak dihitung dari seluruh DPP. Untuk 11/12, isi 11 dan 12.')),
            TextInput::make('base_denominator')->label(__('Penyebut faktor DPP'))->integer()->minValue(1)->default(1)->required(),
            DatePicker::make('valid_from')->label(__('Berlaku dari'))->required(),
            DatePicker::make('valid_until')->label(__('Berlaku sampai'))->afterOrEqual('valid_from')->helperText(__('Kosongkan bila belum ada batas akhir.')),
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
                TextColumn::make('kind')->label(__('Jenis'))->badge()
                    ->formatStateUsing(fn (TaxKind $state): string => $state->label())
                    ->color(fn (TaxKind $state): string => $state === TaxKind::Addition ? 'info' : 'warning'),
                TextColumn::make('rate')->label(__('Tarif'))->formatStateUsing(fn (string $state): string => str_replace('.', ',', rtrim(rtrim($state, '0'), '.')).'%'),
                TextColumn::make('base_factor')->label(__('Faktor DPP'))->state(fn (Tax $record): string => "{$record->base_numerator}/{$record->base_denominator}"),
                TextColumn::make('valid_from')->label(__('Berlaku dari'))->date('d/m/Y', 'UTC')->sortable(),
                TextColumn::make('valid_until')->label(__('Berlaku sampai'))->date('d/m/Y', 'UTC')->placeholder(__('Tanpa batas')),
                self::activeColumn(),
            ])
            ->filters([
                SelectFilter::make('kind')->label(__('Jenis'))->options(TaxKind::options()),
                Filter::make('current')->label(__('Berlaku hari ini'))
                    ->query(fn (Builder $query): Builder => $query->scopes(['validOn' => [now(app(Settings::class)->timezone())->toDateString()]])),
                self::activeFilter(),
            ])
            ->recordActions([self::editAction()])
            ->emptyStateHeading(__('Belum ada pajak'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaxes::route('/')];
    }

    /** @param Tax|null $record */
    protected static function persist(array $data, ?Model $record = null): Model
    {
        return app(SaveTax::class)->execute(auth()->user(), $data, $record);
    }
}
