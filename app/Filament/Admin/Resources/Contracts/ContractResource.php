<?php

namespace App\Filament\Admin\Resources\Contracts;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Contracts\Pages\CreateContract;
use App\Filament\Admin\Resources\Contracts\Pages\EditContract;
use App\Filament\Admin\Resources\Contracts\Pages\ListContracts;
use App\Filament\Admin\Resources\Contracts\Pages\ViewContract;
use App\Filament\Admin\Resources\Contracts\RelationManagers\DocumentsRelationManager;
use App\Filament\Shared\Display;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ContractResource extends Resource
{
    use BelongsToModule;

    protected static ?string $model = Contract::class;

    protected static ?string $slug = 'contracts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 6;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModule(): Module
    {
        return Module::Contract;
    }

    public static function getModelLabel(): string
    {
        return __('kontrak');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kontrak');
    }

    public static function form(Schema $schema): Schema
    {
        return ContractForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ContractInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('vendor'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable(),
                TextColumn::make('title')->label(__('Judul'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem'])->description(fn (Contract $record): ?string => $record->vendor?->name),
                Display::moneyColumn('current_value', __('Nilai'))->sortable()
                    ->description(fn (Contract $record): ?string => Money::of($record->value)->equals(Money::of($record->current_value)) ? null : __('Awal :value', ['value' => Money::of($record->value)->format()])),
                TextColumn::make('ends_at')->label(__('Berakhir'))->date('d/m/Y', 'UTC')->sortable()
                    ->description(fn (Contract $record): ?string => $record->status === ContractStatus::Active && $record->daysLeft() <= 90 ? __(':days hari lagi', ['days' => max(0, $record->daysLeft())]) : null)
                    ->color(fn (Contract $record): ?string => $record->status === ContractStatus::Active && $record->daysLeft() <= 30 ? 'danger' : null),
                Display::badgeColumn('status'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(ContractStatus::options()),
                SelectFilter::make('vendor')->label(__('Vendor'))->relationship('vendor', 'name')->searchable(),
                Filter::make('ending')->label(__('Berakhir dalam 90 hari'))->query(fn (Builder $query): Builder => $query->where('status', ContractStatus::Active)->where('ends_at', '<=', now()->addDays(90)->toDateString())),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada kontrak'))
            ->emptyStateDescription(__('Kontrak dapat dibuat dari pemenang yang sudah disetujui atau langsung untuk vendor aktif.'));
    }

    public static function getRelations(): array
    {
        return [DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListContracts::route('/'), 'create' => CreateContract::route('/create'), 'view' => ViewContract::route('/{record}'), 'edit' => EditContract::route('/{record}/edit')];
    }
}
