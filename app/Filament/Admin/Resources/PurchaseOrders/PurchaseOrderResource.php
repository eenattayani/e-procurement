<?php

namespace App\Filament\Admin\Resources\PurchaseOrders;

use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use Filament\Resources\Resource;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $slug = 'purchase-orders';

    public static function getPages(): array
    {
        return ['index' => ListPurchaseOrders::route('/'), 'view' => ViewPurchaseOrder::route('/{record}')];
    }
}
