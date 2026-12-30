<?php

namespace App\Filament\Admin\Resources\Master\PaymentTerms;

use App\Domain\Master\Actions\SavePaymentTerm;
use App\Domain\Master\Models\PaymentTerm;
use App\Filament\Admin\Resources\Master\MasterResource;
use App\Filament\Admin\Resources\Master\PaymentTerms\Pages\ManagePaymentTerms;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PaymentTermResource extends MasterResource
{
    protected static ?string $model = PaymentTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'payment-terms';

    public static function getModelLabel(): string
    {
        return __('syarat bayar');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Syarat bayar');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Kode'))->required()->maxLength(30),
            TextInput::make('name')->label(__('Nama'))->required()->maxLength(150),
            TextInput::make('due_days')->label(__('Jatuh tempo'))->integer()->suffix(__('hari'))->minValue(0)->maxValue(365)->required(),
            Toggle::make('is_active')->label(__('Aktif'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('due_days')
            ->columns([
                TextColumn::make('code')->label(__('Kode'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('Nama'))->searchable()->sortable()->wrap(),
                TextColumn::make('due_days')->label(__('Jatuh tempo'))->suffix(' '.__('hari'))->sortable(),
                self::activeColumn(),
            ])
            ->filters([self::activeFilter()])
            ->recordActions([self::editAction()])
            ->emptyStateHeading(__('Belum ada syarat bayar'));
    }

    public static function getPages(): array
    {
        return ['index' => ManagePaymentTerms::route('/')];
    }

    /** @param PaymentTerm|null $record */
    protected static function persist(array $data, ?Model $record = null): Model
    {
        return app(SavePaymentTerm::class)->execute(auth()->user(), $data, $record);
    }
}
