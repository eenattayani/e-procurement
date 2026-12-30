<?php

namespace App\Filament\Admin\Resources\CustomFields;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\CustomFields\Pages\CreateCustomField;
use App\Filament\Admin\Resources\CustomFields\Pages\EditCustomField;
use App\Filament\Admin\Resources\CustomFields\Pages\ListCustomFields;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldType;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class CustomFieldResource extends Resource
{
    protected static ?string $model = CustomFieldDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?string $recordTitleAttribute = 'label';

    protected static ?string $slug = 'custom-fields';

    public static function getModelLabel(): string
    {
        return __('field tambahan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Field tambahan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                Select::make('entity')->label(__('Dokumen'))->required()->options(self::labels(CustomFieldEntity::cases())),
                Select::make('type')->label(__('Jenis'))->required()->live()->options(self::labels(CustomFieldType::cases())),
                TextInput::make('label')->label(__('Label'))->required()->maxLength(100),
                TextInput::make('key')->label(__('Kode'))->required()->maxLength(50)->regex('/^[a-z][a-z0-9_]*$/')
                    ->helperText(__('Huruf kecil, angka, dan garis bawah. Dipakai pada ekspor dan API.')),
                TagsInput::make('options')->label(__('Pilihan'))->columnSpanFull()
                    ->visible(fn (Get $get): bool => in_array($get('type'), [CustomFieldType::Select, CustomFieldType::Select->value], true))
                    ->required(),
                TextInput::make('sort')->label(__('Urutan'))->integer()->default(0)->minValue(0)->maxValue(999),
                Toggle::make('is_required')->label(__('Wajib diisi')),
                Toggle::make('show_in_export')->label(__('Tampil di ekspor'))->default(true),
                Toggle::make('is_active')->label(__('Aktif'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('entity')
            ->columns([
                TextColumn::make('entity')->label(__('Dokumen'))->formatStateUsing(fn (CustomFieldEntity $state): string => $state->label())->sortable(),
                TextColumn::make('label')->label(__('Label'))->searchable(),
                TextColumn::make('key')->label(__('Kode'))->searchable(),
                TextColumn::make('type')->label(__('Jenis'))->formatStateUsing(fn (CustomFieldType $state): string => $state->label()),
                IconColumn::make('is_required')->label(__('Wajib'))->boolean(),
                TextColumn::make('is_active')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Nonaktif'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([SelectFilter::make('entity')->label(__('Dokumen'))->options(self::labels(CustomFieldEntity::cases()))])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading(__('Belum ada field tambahan'))
            ->emptyStateDescription(__('Tambahkan field yang dibutuhkan perusahaan Anda pada PR, vendor, PO, atau kontrak.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomFields::route('/'),
            'create' => CreateCustomField::route('/create'),
            'edit' => EditCustomField::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<CustomFieldEntity|CustomFieldType>  $cases
     * @return array<string, string>
     */
    private static function labels(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn (CustomFieldEntity|CustomFieldType $case): array => [$case->value => $case->label()])->all();
    }
}
