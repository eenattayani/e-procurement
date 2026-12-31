<?php

namespace App\Filament\Admin\Resources\PurchaseOrders;

use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Ordering\Models\PurchaseOrderVersion;
use App\Domain\Ordering\OrderReadiness;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Filament\Admin\Resources\Receipts\ReceiptResource;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Shared\Display;
use App\Filament\Shared\InvoiceSections;
use App\Filament\Shared\ReceiptSections;
use App\Support\CustomFields\CustomFieldDisplay;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

final class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var PurchaseOrder $order */
        $order = $schema->getRecord();
        $items = $order->items()->with('unit')->get();
        $package = $order->award?->package;

        return $schema->columns(1)->components([
            ...self::notices($order),
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor'))->suffix($order->version > 1 ? ' ('.__('versi :version', ['version' => $order->version]).')' : null),
                Display::badgeEntry('status'),
                TextEntry::make('vendor.name')->label(__('Vendor'))->columnSpan(['sm' => 2]),
                TextEntry::make('source')->label(__('Sumber'))->formatStateUsing(fn (OrderSource $state): string => $state->label()),
                TextEntry::make('award.package.number')->label($package?->type->label())->visible($package !== null)->color('primary')
                    ->url($package !== null && Gate::allows('view', $package) ? ($package->isTender() ? TenderResource::class : SourcingResource::class)::getUrl('view', ['record' => $package]) : null),
                TextEntry::make('contract.number')->label(__('Kontrak'))->visible($order->contract_id !== null)->color('primary')
                    ->url($order->contract !== null && ContractResource::canAccess() && Gate::allows('view', $order->contract) ? ContractResource::getUrl('view', ['record' => $order->contract]) : null),
                TextEntry::make('requisition_numbers')->label(__('PR'))->listWithLineBreaks()
                    ->state($order->requisitions()->with('division')->orderBy('id')->get()->map(fn (PurchaseRequisition $requisition): string => "{$requisition->number} ({$requisition->division?->name})")->all()),
                TextEntry::make('creator.name')->label(__('Petugas')),
                TextEntry::make('paymentTerm.name')->label(__('Syarat bayar'))->placeholder(__('Belum diisi')),
                TextEntry::make('delivery_at')->label(__('Jadwal kirim'))->date('d/m/Y', 'UTC')->placeholder(__('Belum diisi')),
                TextEntry::make('delivery_address')->label(__('Alamat pengiriman'))->placeholder(__('Belum diisi'))->columnSpan(['sm' => 2]),
                TextEntry::make('note')->label(__('Catatan untuk vendor'))->placeholder('-')->columnSpanFull(),
                ...CustomFieldDisplay::entries($order),
            ]),
            Section::make(__('Item'))->schema([
                RepeatableEntry::make('item_rows')->hiddenLabel()->state(fn () => $items)
                    ->table([TableColumn::make(__('Uraian')), TableColumn::make(__('Jumlah')), TableColumn::make(__('Diterima')), TableColumn::make(__('Ditagih')), TableColumn::make(__('Harga satuan')), TableColumn::make(__('Diskon')), TableColumn::make(__('Total'))])
                    ->schema([
                        TextEntry::make('description')->label(__('Uraian'))->helperText(fn (PurchaseOrderItem $record): ?string => $record->specification),
                        TextEntry::make('quantity')->label(__('Jumlah'))->state(fn (PurchaseOrderItem $record): string => Quantity::format($record->quantity).' '.$record->unit?->name),
                        TextEntry::make('received_quantity')->label(__('Diterima'))->formatStateUsing(fn (string $state): string => Quantity::format($state)),
                        TextEntry::make('invoiced_quantity')->label(__('Ditagih'))->formatStateUsing(fn (string $state): string => Quantity::format($state)),
                        Display::moneyEntry('unit_price', __('Harga satuan')), Display::moneyEntry('discount', __('Diskon')), Display::moneyEntry('line_total', __('Total')),
                    ]),
            ]),
            Section::make(__('Nilai'))->columns(['default' => 1, 'sm' => 2, 'lg' => 5])->schema([
                Display::moneyEntry('subtotal', __('Jumlah harga')), Display::moneyEntry('discount', __('Diskon')), Display::moneyEntry('tax_base', __('Sebelum pajak')),
                Display::moneyEntry('tax_total', __('Pajak')), Display::moneyEntry('total', __('Total'))->weight('bold'),
                TextEntry::make('tax_rows')->label(__('Rincian pajak'))->placeholder(__('Tanpa pajak'))->listWithLineBreaks()->columnSpanFull()
                    ->state($order->taxes()->orderBy('id')->get()->map(fn (DocumentTax $tax): string => $tax->name.': '.Money::of($tax->tax_amount)->format())->all()),
            ]),
            ...self::quotes($order),
            ...($order->sent_at === null ? [] : [ReceiptSections::forOrder($order, false, fn (Receipt $record): ?string => Gate::allows('view', $record) ? ReceiptResource::getUrl('view', ['record' => $record]) : null)]),
            ...($order->sent_at === null || Gate::denies('viewAny', Invoice::class) ? [] : [InvoiceSections::forOrder($order, false, fn (Invoice $record): string => InvoiceResource::getUrl('view', ['record' => $record]))]),
            ...self::versions($order),
            ApprovalSections::steps($order),
            ApprovalSections::timeline($order, ['order', 'approval']),
        ]);
    }

    /** @return list<Section> */
    private static function quotes(PurchaseOrder $order): array
    {
        $quotes = $order->requisition?->directQuotes()->with(['vendor', 'file'])->orderBy('amount')->get();

        return $quotes === null ? [] : [Section::make(__('Penawaran yang dicatat'))->schema([
            RepeatableEntry::make('quote_rows')->hiddenLabel()->state(fn () => $quotes)->placeholder(__('Belum ada penawaran. Catat di halaman PR.'))
                ->table([TableColumn::make(__('Vendor')), TableColumn::make(__('Tanggal')), TableColumn::make(__('Nilai')), TableColumn::make(__('Berkas'))])
                ->schema([
                    TextEntry::make('vendor.name')->label(__('Vendor')), TextEntry::make('quoted_at')->label(__('Tanggal'))->date('d/m/Y', 'UTC'), Display::moneyEntry('amount', __('Nilai')),
                    TextEntry::make('file.original_name')->label(__('Berkas'))->color('primary')->url(fn (DirectQuote $record): ?string => $record->file?->url())->openUrlInNewTab(),
                ]),
        ])];
    }

    /** @return list<Section> */
    private static function versions(PurchaseOrder $order): array
    {
        $versions = $order->versions()->reorder('version', 'desc')->get();

        return $versions->isEmpty() ? [] : [Section::make(__('Versi yang disetujui'))->schema([
            RepeatableEntry::make('version_rows')->hiddenLabel()->state(fn () => $versions)
                ->table([TableColumn::make(__('Versi')), TableColumn::make(__('Total')), TableColumn::make(__('Disetujui')), TableColumn::make(__('Dikirim')), TableColumn::make(__('Alasan revisi')), TableColumn::make(__('PDF'))])
                ->schema([
                    TextEntry::make('version')->label(__('Versi')),
                    TextEntry::make('total')->label(__('Total'))->state(fn (PurchaseOrderVersion $record): string => Money::of((string) $record->snapshot['total'])->format()),
                    TextEntry::make('approved_at')->label(__('Disetujui'))->dateTime('d/m/Y H:i'),
                    TextEntry::make('sent_at')->label(__('Dikirim'))->dateTime('d/m/Y H:i')->placeholder(__('Belum dikirim')),
                    TextEntry::make('reason')->label(__('Alasan revisi'))->placeholder('-'),
                    TextEntry::make('pdf')->label(__('PDF'))->state(__('Unduh'))->color('primary')->url(fn (PurchaseOrderVersion $record): string => route('orders.pdf', ['order' => $order->id, 'version' => $record->version]))->openUrlInNewTab(),
                ]),
        ])];
    }

    /** @return list<Callout> */
    private static function notices(PurchaseOrder $order): array
    {
        $notices = [];

        if ($order->status === OrderStatus::Draft) {
            $problems = app(OrderReadiness::class)->problems($order);
            $notices[] = $problems === []
                ? Callout::make(__('Siap diajukan'))->success()->description(__('Sisa anggaran diperiksa saat PO diajukan.'))
                : Callout::make(__('Belum dapat diajukan'))->info()->description(implode(' ', $problems));

            if ($order->version > 1) {
                $notices[] = Callout::make(__('Sedang direvisi'))->warning()->description(__('Vendor yang sudah menerima PO ini masih melihat versi terakhir yang dikirim. Alasan revisi: :reason', ['reason' => $order->revision_reason]));
            }
        }

        if ($order->is_over_budget) {
            $notices[] = Callout::make(__('Melebihi anggaran'))->warning()->description(__('PO ini membutuhkan persetujuan tambahan dari Finance.'));
        }

        if ($order->acknowledged_at !== null) {
            $notices[] = Callout::make(__('Dikonfirmasi vendor'))->success()->description(trim(__('Oleh :name.', ['name' => $order->acknowledger?->name]).' '.$order->acknowledgement_note));
        }

        if ($order->status === OrderStatus::Cancelled) {
            $notices[] = Callout::make(__('PO dibatalkan'))->danger()->description((string) $order->cancel_reason);
        }

        return $notices;
    }
}
