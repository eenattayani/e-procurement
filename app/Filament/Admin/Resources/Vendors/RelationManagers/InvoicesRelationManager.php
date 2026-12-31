<?php

namespace App\Filament\Admin\Resources\Vendors\RelationManagers;

use App\Domain\Invoicing\Models\Invoice;
use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Filament\Shared\Display;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InvoicesRelationManager extends RelationManager
{
    protected static string $relationship = 'invoices';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Riwayat invoice');
    }

    public function table(Table $table): Table
    {
        return $table
            // Draft invoice milik vendor belum menjadi urusan petugas.
            ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('submitted_at')->with('purchaseOrder'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->color('primary')->url(fn (Invoice $record): string => InvoiceResource::getUrl('view', ['record' => $record]))
                    ->description(fn (Invoice $record): string => $record->vendor_invoice_number),
                TextColumn::make('purchaseOrder.number')->label(__('PO')),
                TextColumn::make('invoice_date')->label(__('Tanggal'))->date('d/m/Y', 'UTC')->sortable(),
                Display::moneyColumn('total', __('Total'))->sortable(),
                Display::moneyColumn('paid_total', __('Sudah dibayar')),
                Display::badgeColumn('status'),
            ])
            ->emptyStateHeading(__('Belum ada invoice dari vendor ini'));
    }
}
