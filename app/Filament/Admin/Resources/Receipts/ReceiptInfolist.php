<?php

namespace App\Filament\Admin\Resources\Receipts;

use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Enums\ReceiptType;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Domain\Receiving\Models\ReceiptReturn;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Shared\Display;
use App\Support\Money\Quantity;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

final class ReceiptInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var Receipt $receipt */
        $receipt = $schema->getRecord();
        $order = $receipt->purchaseOrder;
        $quantity = fn (string $name, string $label): TextEntry => TextEntry::make($name)->label($label)->formatStateUsing(fn (string $state): string => Quantity::format($state));

        return $schema->columns(1)->components([
            ...match ($receipt->status) {
                ReceiptStatus::Draft => [Callout::make(__('Menunggu pemeriksaan'))->info()->description(__('Unggah surat jalan dan foto, lalu catat hasil pemeriksaan. Jumlah PO belum berubah.'))],
                ReceiptStatus::Inspected => [Callout::make(__('Menunggu pengesahan'))->info()->description(__('Setelah disahkan, jumlah diterima pada PO bertambah, BAST dibuat, dan vendor dapat menagih.'))],
                ReceiptStatus::Cancelled => [Callout::make(__('Penerimaan dibatalkan'))->danger()->description((string) $receipt->cancel_reason)],
                default => [],
            },
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor')),
                Display::badgeEntry('status'),
                TextEntry::make('purchaseOrder.number')->label(__('PO'))->color('primary')->url($order !== null && Gate::allows('view', $order) ? PurchaseOrderResource::getUrl('view', ['record' => $order]) : null),
                TextEntry::make('purchaseOrder.vendor.name')->label(__('Vendor')),
                TextEntry::make('type')->label(__('Jenis'))->formatStateUsing(fn (ReceiptType $state): string => $state->label()),
                TextEntry::make('term.name')->label(__('Termin'))->visible($receipt->contract_term_id !== null),
                TextEntry::make('received_at')->label(__('Tanggal terima'))->date('d/m/Y', 'UTC'),
                TextEntry::make('delivery_note_number')->label(__('Nomor surat jalan'))->placeholder('-'),
                TextEntry::make('creator.name')->label(__('Dicatat oleh')),
                TextEntry::make('inspector.name')->label(__('Diperiksa oleh'))->placeholder(__('Belum'))->visible($receipt->inspected_at !== null)->helperText($receipt->inspected_at?->format('d/m/Y')),
                TextEntry::make('poster.name')->label(__('Disahkan oleh'))->visible($receipt->posted_at !== null),
                TextEntry::make('note')->label(__('Catatan'))->placeholder('-')->columnSpanFull(),
            ]),
            Section::make(__('Hasil pemeriksaan'))->schema([
                RepeatableEntry::make('item_rows')->hiddenLabel()->state(fn () => $receipt->items()->with('orderItem.unit')->get())
                    ->table([TableColumn::make(__('Uraian')), TableColumn::make(__('Datang')), TableColumn::make(__('Diterima baik')), TableColumn::make(__('Ditolak')), TableColumn::make(__('Diretur')), TableColumn::make(__('Ketidaksesuaian'))])
                    ->schema([
                        TextEntry::make('orderItem.description')->label(__('Uraian'))->helperText(fn (ReceiptItem $record): ?string => $record->orderItem?->unit?->name),
                        $quantity('quantity_received', __('Datang')), $quantity('quantity_accepted', __('Diterima baik')), $quantity('quantity_rejected', __('Ditolak')), $quantity('quantity_returned', __('Diretur')),
                        TextEntry::make('nonconformity')->label(__('Ketidaksesuaian'))->placeholder('-'),
                    ]),
            ]),
            Section::make(__('Retur'))->visible($receipt->posted_at !== null)->schema([
                RepeatableEntry::make('return_rows')->hiddenLabel()->state(fn () => $receipt->returns()->with(['item.orderItem', 'recorder'])->orderBy('receipt_returns.id')->get())->placeholder(__('Belum ada retur.'))
                    ->table([TableColumn::make(__('Tanggal')), TableColumn::make(__('Uraian')), TableColumn::make(__('Jumlah')), TableColumn::make(__('Alasan')), TableColumn::make(__('Dicatat oleh'))])
                    ->schema([
                        TextEntry::make('returned_at')->label(__('Tanggal'))->date('d/m/Y', 'UTC'), TextEntry::make('description')->label(__('Uraian'))->state(fn (ReceiptReturn $record): ?string => $record->item?->orderItem?->description),
                        $quantity('quantity', __('Jumlah')), TextEntry::make('reason')->label(__('Alasan')), TextEntry::make('recorder.name')->label(__('Dicatat oleh')),
                    ]),
            ]),
            ApprovalSections::timeline($receipt, ['receipt']),
        ]);
    }
}
