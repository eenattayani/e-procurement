<?php

namespace App\Filament\Admin\Resources\Receipts;

use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Enums\ReceiptType;
use App\Domain\Receiving\Models\Receipt;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Receipts\Pages\CreateReceipt;
use App\Filament\Admin\Resources\Receipts\Pages\EditReceipt;
use App\Filament\Admin\Resources\Receipts\Pages\ListReceipts;
use App\Filament\Admin\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Admin\Resources\Receipts\RelationManagers\FilesRelationManager;
use App\Filament\Shared\Display;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ReceiptResource extends Resource
{
    protected static ?string $model = Receipt::class;

    protected static ?string $slug = 'receipts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 7;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('penerimaan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Penerimaan');
    }

    public static function infolist(Schema $schema): Schema
    {
        return ReceiptInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['purchaseOrder.vendor', 'term']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable(),
                TextColumn::make('purchaseOrder.number')->label(__('PO'))->searchable()->description(fn (Receipt $record): ?string => $record->purchaseOrder?->vendor?->name)->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('type')->label(__('Jenis'))->formatStateUsing(fn (ReceiptType $state): string => $state->label())->description(fn (Receipt $record): ?string => $record->term?->name),
                TextColumn::make('received_at')->label(__('Tanggal terima'))->date('d/m/Y', 'UTC')->sortable(),
                Display::badgeColumn('status'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(ReceiptStatus::options()),
                SelectFilter::make('type')->label(__('Jenis'))->options(ReceiptType::options()),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada penerimaan'))
            ->emptyStateDescription(__('Penerimaan dicatat untuk PO yang sudah dikonfirmasi vendor.'));
    }

    public static function getRelations(): array
    {
        return [FilesRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListReceipts::route('/'), 'create' => CreateReceipt::route('/create'), 'view' => ViewReceipt::route('/{record}'), 'edit' => EditReceipt::route('/{record}/edit')];
    }
}
