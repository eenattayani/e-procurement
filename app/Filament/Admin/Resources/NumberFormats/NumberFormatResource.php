<?php

namespace App\Filament\Admin\Resources\NumberFormats;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\NumberFormats\Pages\EditNumberFormat;
use App\Filament\Admin\Resources\NumberFormats\Pages\ListNumberFormats;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Numbering\DocumentType;
use App\Support\Numbering\ResetPeriod;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class NumberFormatResource extends Resource
{
    protected static ?string $model = DocumentNumberFormat::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?string $slug = 'number-formats';

    public static function getModelLabel(): string
    {
        return __('format nomor');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Format nomor');
    }

    /** Baris dibuat oleh data referensi, satu untuk setiap jenis dokumen. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof DocumentNumberFormat ? $record->document_type->label() : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('pattern')->label(__('Format'))->required()->maxLength(60)->columnSpanFull()
                    ->helperText(__('Kode: {YYYY} tahun, {YY} tahun dua digit, {MM} bulan, {SEQ} nomor urut. Contoh: PR/{YYYY}/{MM}/{SEQ}')),
                Select::make('reset_period')->label(__('Reset nomor urut'))->required()
                    ->options(collect(ResetPeriod::cases())->mapWithKeys(fn (ResetPeriod $case): array => [$case->value => $case->label()])->all()),
                TextInput::make('padding')->label(__('Jumlah digit'))->integer()->required()->minValue(3)->maxValue(10),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated(false)
            ->columns([
                TextColumn::make('document_type')->label(__('Dokumen'))->formatStateUsing(fn (DocumentType $state): string => $state->label()),
                TextColumn::make('pattern')->label(__('Format')),
                TextColumn::make('example')->label(__('Contoh'))
                    ->state(fn (DocumentNumberFormat $record): string => $record->render(1, now(app(Settings::class)->timezone()))),
                TextColumn::make('reset_period')->label(__('Reset'))->formatStateUsing(fn (ResetPeriod $state): string => $state->label()),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNumberFormats::route('/'),
            'edit' => EditNumberFormat::route('/{record}/edit'),
        ];
    }
}
