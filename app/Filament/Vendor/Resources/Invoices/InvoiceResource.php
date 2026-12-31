<?php

namespace App\Filament\Vendor\Resources\Invoices;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Filament\Shared\Display;
use App\Filament\Shared\InvoiceSections;
use App\Filament\Vendor\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Vendor\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Vendor\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Vendor\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Vendor\Resources\Orders\OrderResource;
use App\Filament\Vendor\VendorAccount;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $slug = 'invoices';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'vendor_invoice_number';

    public static function getModelLabel(): string
    {
        return __('invoice');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Invoice');
    }

    public static function canAccess(): bool
    {
        return VendorAccount::find() !== null;
    }

    /** @return Builder<Invoice> */
    public static function getEloquentQuery(): Builder
    {
        return Invoice::query()->scopes(['forVendor' => [VendorAccount::current()]]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('purchaseOrder'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('vendor_invoice_number')->label(__('Nomor invoice'))->searchable()->description(fn (Invoice $record): ?string => $record->purchaseOrder?->number),
                TextColumn::make('invoice_date')->label(__('Tanggal'))->date('d/m/Y', 'UTC')->sortable(),
                Display::moneyColumn('total', __('Total')),
                Display::moneyColumn('paid_total', __('Dibayar')),
                TextColumn::make('due_at')->label(__('Jatuh tempo'))->date('d/m/Y', 'UTC')->placeholder('-'),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (InvoiceStatus $state): string => $state->vendorLabel())->color(fn (InvoiceStatus $state): string => $state->vendorColor()),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada invoice'))
            ->emptyStateDescription(__('Buka PO yang barangnya sudah diterima, lalu pilih Buat invoice.'));
    }

    public static function infolist(Schema $schema): Schema
    {
        /** @var Invoice $invoice */
        $invoice = $schema->getRecord();

        return $schema->columns(1)->components([
            ...match (true) {
                $invoice->status === InvoiceStatus::Draft && $invoice->return_reason !== null => [Callout::make(__('Perlu diperbaiki'))->warning()->description($invoice->return_reason)],
                $invoice->status === InvoiceStatus::Draft => [Callout::make(__('Belum diajukan'))->info()->description(__('Periksa isinya, lalu pilih Ajukan.'))],
                $invoice->status === InvoiceStatus::Rejected => [Callout::make(__('Invoice ditolak'))->danger()->description((string) $invoice->return_reason)],
                default => [],
            },
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('vendor_invoice_number')->label(__('Nomor invoice')),
                InvoiceSections::status(true),
                TextEntry::make('purchaseOrder.number')->label(__('PO'))->color('primary')->url(OrderResource::getUrl('view', ['record' => $invoice->purchase_order_id])),
                TextEntry::make('invoice_date')->label(__('Tanggal invoice'))->date('d/m/Y', 'UTC'),
                TextEntry::make('tax_invoice_number')->label(__('Nomor faktur pajak'))->placeholder('-'),
                TextEntry::make('term.name')->label(__('Termin'))->visible($invoice->contract_term_id !== null),
                TextEntry::make('submitted_at')->label(__('Diajukan'))->dateTime('d/m/Y H:i')->placeholder(__('Belum')),
                TextEntry::make('due_at')->label(__('Jatuh tempo'))->date('d/m/Y', 'UTC')->placeholder(__('Setelah disetujui')),
                Display::files('file_links', fn (Invoice $record) => $record->files()->orderBy('id')->get()),
                TextEntry::make('note')->label(__('Catatan'))->placeholder('-')->columnSpanFull(),
            ]),
            InvoiceSections::items($invoice, true),
            InvoiceSections::totals($invoice),
            InvoiceSections::payments($invoice, true),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListInvoices::route('/'), 'create' => CreateInvoice::route('/create'), 'view' => ViewInvoice::route('/{record}'), 'edit' => EditInvoice::route('/{record}/edit')];
    }
}
