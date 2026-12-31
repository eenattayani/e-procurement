<?php

namespace App\Filament\Vendor\Resources\Orders;

use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Shared\Display;
use App\Filament\Shared\InvoiceSections;
use App\Filament\Shared\ReceiptSections;
use App\Filament\Vendor\Resources\Invoices\InvoiceResource;
use App\Filament\Vendor\Resources\Orders\Pages\ListOrders;
use App\Filament\Vendor\Resources\Orders\Pages\ViewOrder;
use App\Filament\Vendor\VendorAccount;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Isinya selalu dari versi terakhir yang dikirim, sehingga revisi yang belum disetujui tidak terlihat vendor. */
class OrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $slug = 'orders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('PO');
    }

    public static function getPluralModelLabel(): string
    {
        return __('PO');
    }

    public static function canAccess(): bool
    {
        return VendorAccount::find() !== null;
    }

    /** @return Builder<PurchaseOrder> */
    public static function getEloquentQuery(): Builder
    {
        return PurchaseOrder::query()->scopes(['forVendor' => [VendorAccount::current()]]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['versions' => fn ($versions) => $versions->whereNotNull('sent_at')]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable(),
                TextColumn::make('sent_version')->label(__('Versi'))->state(fn (PurchaseOrder $record): ?int => $record->versions->last()?->version),
                Display::moneyColumn('sent_total', __('Total'))->state(fn (PurchaseOrder $record): ?string => $record->versions->last()->snapshot['total'] ?? null),
                TextColumn::make('sent_delivery')->label(__('Jadwal kirim'))->state(fn (PurchaseOrder $record): ?string => $record->versions->last()->snapshot['delivery_at'] ?? null)->date('d/m/Y', 'UTC'),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (OrderStatus $state): string => $state->vendorLabel())->color(fn (OrderStatus $state): string => $state->vendorColor()),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('Belum ada PO'))
            ->emptyStateDescription(__('PO yang dikirim ke perusahaan Anda akan muncul di sini.'));
    }

    public static function infolist(Schema $schema): Schema
    {
        /** @var PurchaseOrder $order */
        $order = $schema->getRecord();
        $version = $order->sentVersion();
        /** @var array<string, mixed> $content */
        $content = $version->snapshot ?? [];
        $isRevising = in_array($order->status, [OrderStatus::Draft, OrderStatus::PendingApproval, OrderStatus::Approved], true);

        return $schema->columns(1)->components([
            ...($isRevising ? [Callout::make(__('Sedang direvisi'))->warning()->description(__('Tunggu versi baru sebelum mengirim barang. Yang tampil di bawah adalah versi terakhir yang dikirim.'))] : []),
            ...($order->status === OrderStatus::Sent ? [Callout::make(__('Menunggu konfirmasi Anda'))->info()->description(__('Periksa isinya, lalu konfirmasi.'))] : []),
            ...($order->status === OrderStatus::Cancelled ? [Callout::make(__('PO dibatalkan'))->danger()->description((string) $order->cancel_reason)] : []),
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor')),
                TextEntry::make('sent_version')->label(__('Versi'))->state($version?->version),
                TextEntry::make('sent_on')->label(__('Dikirim'))->state($version?->sent_at)->dateTime('d/m/Y H:i'),
                TextEntry::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (OrderStatus $state): string => $state->vendorLabel())->color(fn (OrderStatus $state): string => $state->vendorColor()),
                TextEntry::make('payment_term_name')->label(__('Syarat bayar'))->state($content['payment_term'] ?? null)->placeholder('-'),
                TextEntry::make('sent_delivery')->label(__('Jadwal kirim'))->state($content['delivery_at'] ?? null)->date('d/m/Y', 'UTC')->placeholder('-'),
                TextEntry::make('sent_address')->label(__('Alamat pengiriman'))->state($content['delivery_address'] ?? null)->placeholder('-')->columnSpan(['sm' => 2]),
                TextEntry::make('sent_note')->label(__('Catatan'))->state($content['note'] ?? null)->placeholder('-')->columnSpanFull(),
            ]),
            Section::make(__('Item'))->schema([
                RepeatableEntry::make('sent_items')->hiddenLabel()->state(array_map(fn (array $item): array => [...$item, 'quantity' => Quantity::format((string) $item['quantity']).' '.$item['unit']], $content['items'] ?? []))
                    ->table([TableColumn::make(__('Uraian')), TableColumn::make(__('Jumlah')), TableColumn::make(__('Harga satuan')), TableColumn::make(__('Diskon')), TableColumn::make(__('Total'))])
                    ->schema([
                        TextEntry::make('description')->label(__('Uraian')), TextEntry::make('quantity')->label(__('Jumlah')),
                        Display::moneyEntry('unit_price', __('Harga satuan')), Display::moneyEntry('discount', __('Diskon')), Display::moneyEntry('line_total', __('Total')),
                    ]),
            ]),
            Section::make(__('Nilai'))->columns(['default' => 1, 'sm' => 3])->schema([
                Display::moneyEntry('sent_base', __('Sebelum pajak'))->state($content['tax_base'] ?? null),
                TextEntry::make('sent_taxes')->label(__('Pajak'))->placeholder(__('Tanpa pajak'))->listWithLineBreaks()
                    ->state(array_map(fn (array $tax): string => $tax['name'].': '.Money::of($tax['amount'])->format(), $content['taxes'] ?? [])),
                Display::moneyEntry('sent_total', __('Total'))->state($content['total'] ?? null)->weight('bold'),
            ]),
            ReceiptSections::forOrder($order, true),
            InvoiceSections::forOrder($order, true, fn (Invoice $record): string => InvoiceResource::getUrl('view', ['record' => $record])),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/'), 'view' => ViewOrder::route('/{record}')];
    }
}
