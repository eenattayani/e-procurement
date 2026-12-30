<?php

namespace App\Filament\Admin\Resources\Master\Holidays;

use App\Domain\Master\Actions\DeleteHoliday;
use App\Domain\Master\Actions\SaveHoliday;
use App\Domain\Master\Models\Holiday;
use App\Filament\Admin\Resources\Master\Holidays\Pages\ManageHolidays;
use App\Filament\Admin\Resources\Master\MasterResource;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class HolidayResource extends MasterResource
{
    protected static ?string $model = Holiday::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'holidays';

    public static function getModelLabel(): string
    {
        return __('hari libur');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Hari libur');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            DatePicker::make('date')->label(__('Tanggal'))->required()->helperText(__('Sabtu dan Minggu selalu dianggap libur.')),
            TextInput::make('name')->label(__('Keterangan'))->required()->maxLength(150),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->label(__('Tanggal'))->date('d/m/Y', 'UTC')->sortable(),
                TextColumn::make('name')->label(__('Keterangan'))->searchable(),
            ])
            ->recordActions([
                self::editAction(),
                DeleteAction::make()->using(function (Holiday $record): bool {
                    app(DeleteHoliday::class)->execute(auth()->user(), $record);

                    return true;
                }),
            ])
            ->emptyStateHeading(__('Belum ada hari libur'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageHolidays::route('/')];
    }

    /** @param Holiday|null $record */
    protected static function persist(array $data, ?Model $record = null): Model
    {
        return app(SaveHoliday::class)->execute(auth()->user(), $data, $record);
    }
}
