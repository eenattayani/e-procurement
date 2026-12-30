<?php

namespace App\Filament\Admin\Resources\PurchaseOrders;

use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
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

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $slug = 'purchase-orders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 5;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('PO');
    }

    public static function getPluralModelLabel(): string
    {
        return __('PO');
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrderInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('vendor'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable()
                    ->description(fn (PurchaseOrder $record): ?string => $record->version > 1 ? __('Versi :version', ['version' => $record->version]) : null),
                TextColumn::make('vendor.name')->label(__('Vendor'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('source')->label(__('Sumber'))->formatStateUsing(fn (OrderSource $state): string => $state->label()),
                Display::moneyColumn('total', __('Total'))->sortable(),
                TextColumn::make('delivery_at')->label(__('Jadwal kirim'))->date('d/m/Y', 'UTC')->sortable()->placeholder(__('Belum diisi')),
                Display::badgeColumn('status'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(OrderStatus::options()),
                SelectFilter::make('source')->label(__('Sumber'))->options(OrderSource::options()),
                SelectFilter::make('vendor')->label(__('Vendor'))->relationship('vendor', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada PO'))
            ->emptyStateDescription(__('PO dibuat dari RFQ atau tender yang pemenangnya sudah disetujui, atau dari PR pembelian langsung.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'), 'create' => CreatePurchaseOrder::route('/create'), 'view' => ViewPurchaseOrder::route('/{record}'), 'edit' => EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
