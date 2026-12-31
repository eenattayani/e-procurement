<?php

namespace App\Filament\Shared;

use App\Domain\Invoicing\Enums\InvoiceFileKind;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Invoicing\Models\InvoicePayment;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Closure;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;

/** Bagian invoice yang sama untuk Finance dan portal vendor. */
final class InvoiceSections
{
    /** @param Closure(Invoice): ?string $url */
    public static function forOrder(PurchaseOrder $order, bool $forVendor, Closure $url): Section
    {
        return Section::make(__('Invoice'))->schema([
            RepeatableEntry::make('invoice_rows')->hiddenLabel()->placeholder(__('Belum ada invoice.'))
                ->state(fn () => $order->invoices()->when(! $forVendor, fn ($query) => $query->whereNotNull('submitted_at'))->get())
                ->table([TableColumn::make(__('Nomor invoice')), TableColumn::make(__('Tanggal')), TableColumn::make(__('Total')), TableColumn::make(__('Dibayar')), TableColumn::make(__('Status'))])
                ->schema([
                    TextEntry::make('vendor_invoice_number')->label(__('Nomor invoice'))->color('primary')->url($url), TextEntry::make('invoice_date')->label(__('Tanggal'))->date('d/m/Y', 'UTC'),
                    Display::moneyEntry('total', __('Total')), Display::moneyEntry('paid_total', __('Dibayar')), self::status($forVendor),
                ]),
        ]);
    }

    public static function status(bool $forVendor): TextEntry
    {
        return $forVendor
            ? TextEntry::make('status')->label(__('Status'))->badge()->formatStateUsing(fn ($state): string => $state->vendorLabel())->color(fn ($state): string => $state->vendorColor())
            : Display::badgeEntry('status');
    }

    /** @return list<TextEntry> Satu isian per jenis, agar invoice dan faktur pajak tidak tertukar */
    public static function files(): array
    {
        return array_map(fn (InvoiceFileKind $kind): TextEntry => Display::files($kind->value, fn (Invoice $record) => array_filter([$record->file($kind)]))->label($kind->label()), InvoiceFileKind::cases());
    }

    public static function items(Invoice $invoice, bool $forVendor): Section
    {
        $items = $invoice->items()->with(['orderItem.unit', ...($forVendor ? [] : ['match'])])->get();

        return Section::make($forVendor ? __('Item') : __('Item dan hasil pencocokan'))->schema([
            RepeatableEntry::make('item_rows')->hiddenLabel()->state(fn () => $items)
                ->table([
                    TableColumn::make(__('Uraian')), TableColumn::make(__('Jumlah')), TableColumn::make(__('Harga satuan')), TableColumn::make(__('Diskon')), TableColumn::make(__('Total')),
                    ...($forVendor ? [] : [TableColumn::make(__('Pencocokan'))]),
                ])
                ->schema([
                    TextEntry::make('orderItem.description')->label(__('Uraian')),
                    TextEntry::make('quantity')->label(__('Jumlah'))->state(fn (InvoiceItem $record): string => Quantity::format($record->quantity).' '.$record->orderItem?->unit?->name),
                    Display::moneyEntry('unit_price', __('Harga satuan')), Display::moneyEntry('discount', __('Diskon')), Display::moneyEntry('line_total', __('Total')),
                    ...($forVendor ? [] : [
                        TextEntry::make('match_summary')->label(__('Pencocokan'))->state(fn (InvoiceItem $record): ?string => $record->match?->summary())->placeholder(__('Belum dicocokkan'))
                            ->color(fn (InvoiceItem $record): ?string => $record->match === null ? null : ($record->match->is_matched ? 'success' : 'danger')),
                    ]),
                ]),
        ]);
    }

    public static function totals(Invoice $invoice): Section
    {
        return Section::make(__('Nilai'))->columns(['default' => 1, 'sm' => 2, 'lg' => 5])->schema([
            Display::moneyEntry('tax_base', __('Sebelum pajak')), Display::moneyEntry('tax_total', __('Pajak')), Display::moneyEntry('total', __('Total invoice'))->weight('bold'),
            Display::moneyEntry('withholding_total', __('PPh dipotong')), Display::moneyEntry('payable', __('Yang dibayar'))->weight('bold'),
            TextEntry::make('tax_rows')->label(__('Rincian pajak'))->placeholder(__('Tanpa pajak'))->listWithLineBreaks()->columnSpanFull()
                ->state($invoice->taxes()->orderBy('id')->get()->toBase()->map(fn (DocumentTax $tax): string => "{$tax->name} (".Quantity::format($tax->rate).'%): '.Money::of($tax->tax_amount)->format())->all()),
        ]);
    }

    public static function payments(Invoice $invoice, bool $forVendor): Section
    {
        return Section::make(__('Pembayaran'))->schema([
            TextEntry::make('outstanding')->label(__('Sisa tagihan'))->weight('bold')->state($invoice->approved_at === null ? null : $invoice->outstanding()->format())->placeholder(__('Menunggu persetujuan')),
            RepeatableEntry::make('payment_rows')->hiddenLabel()->state(fn () => $invoice->payments()->with(['bankAccount', 'file', 'recorder'])->get())->placeholder(__('Belum ada pembayaran.'))
                ->table([
                    TableColumn::make(__('Tanggal')), TableColumn::make(__('Nominal')), TableColumn::make(__('Referensi')), TableColumn::make(__('Rekening tujuan')),
                    ...($forVendor ? [] : [TableColumn::make(__('Bukti')), TableColumn::make(__('Dicatat oleh'))]),
                ])
                ->schema([
                    TextEntry::make('paid_at')->label(__('Tanggal'))->date('d/m/Y', 'UTC'), Display::moneyEntry('amount', __('Nominal')), TextEntry::make('reference')->label(__('Referensi')),
                    TextEntry::make('account')->label(__('Rekening tujuan'))->state(fn (InvoicePayment $record): string => trim("{$record->bankAccount?->bank_name} {$record->bankAccount?->maskedNumber()}")),
                    ...($forVendor ? [] : [Display::files('file_links', fn (InvoicePayment $record) => array_filter([$record->file])), TextEntry::make('recorder.name')->label(__('Dicatat oleh'))]),
                ]),
        ]);
    }
}
