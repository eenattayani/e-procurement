<?php

namespace App\Filament\Shared;

use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Support\Money\Quantity;
use Closure;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Builder;

/** Riwayat penerimaan pada halaman PO. Vendor hanya melihat yang sudah disahkan. */
final class ReceiptSections
{
    /** @param (Closure(Receipt): ?string)|null $url */
    public static function forOrder(PurchaseOrder $order, bool $forVendor, ?Closure $url = null): Section
    {
        $receipts = $order->receipts()->with(['items.orderItem.unit', 'term', 'files'])->when($forVendor, fn (Builder $query) => $query->whereNotNull('posted_at'))->get();

        return Section::make(__('Penerimaan'))->schema([
            RepeatableEntry::make('receipt_rows')->hiddenLabel()->state(fn () => $receipts)->placeholder(__('Belum ada penerimaan.'))
                ->table([TableColumn::make(__('Nomor'))->width('10.5rem'), TableColumn::make(__('Tanggal'))->width('7.5rem'), TableColumn::make(__('Hasil')), TableColumn::make(__('Berkas')), TableColumn::make(__('Status'))->width('8rem')])
                ->schema([
                    TextEntry::make('number')->label(__('Nomor'))->color($url === null ? null : 'primary')->url($url)->helperText(fn (Receipt $record): ?string => $record->term?->name),
                    TextEntry::make('received_at')->label(__('Tanggal'))->date('d/m/Y', 'UTC'),
                    TextEntry::make('summary')->label(__('Hasil'))->listWithLineBreaks()->state(fn (Receipt $record): array => $record->items->toBase()->map(self::summary(...))->all()),
                    Display::files('file_links', fn (Receipt $record) => $record->files), Display::badgeEntry('status'),
                ]),
        ]);
    }

    private static function summary(ReceiptItem $item): string
    {
        $text = "{$item->orderItem?->description}: ".__(':quantity :unit baik', ['quantity' => Quantity::format($item->quantity_accepted), 'unit' => $item->orderItem?->unit?->name]);

        if (Quantity::compare($item->quantity_rejected, '0') > 0) {
            $text .= __(', :quantity ditolak (:reason)', ['quantity' => Quantity::format($item->quantity_rejected), 'reason' => $item->nonconformity]);
        }

        return $text.(Quantity::compare($item->quantity_returned, '0') > 0 ? __(', :quantity diretur', ['quantity' => Quantity::format($item->quantity_returned)]) : '');
    }
}
