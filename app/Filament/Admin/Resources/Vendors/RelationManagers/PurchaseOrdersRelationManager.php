<?php

namespace App\Filament\Admin\Resources\Vendors\RelationManagers;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Shared\Display;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Riwayat transaksi vendor (M05). Hanya baca, dan hanya tampil bila peran boleh melihat dokumennya. */
class PurchaseOrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'purchaseOrders';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Riwayat PO');
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->color('primary')->url(fn (PurchaseOrder $record): string => PurchaseOrderResource::getUrl('view', ['record' => $record])),
                TextColumn::make('created_at')->label(__('Dibuat'))->date('d/m/Y')->sortable(),
                Display::moneyColumn('total', __('Total'))->sortable(),
                TextColumn::make('delivery_at')->label(__('Jadwal kirim'))->date('d/m/Y', 'UTC')->placeholder('-'),
                Display::badgeColumn('status'),
            ])
            ->filters([SelectFilter::make('status')->label(__('Status'))->multiple()->options(OrderStatus::options())])
            ->emptyStateHeading(__('Belum ada PO untuk vendor ini'));
    }
}
