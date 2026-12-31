<?php

namespace App\Filament\Vendor\Resources\Invoices;

use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Invoicing\Enums\InvoiceFileKind;
use App\Domain\Invoicing\InvoiceSources;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Filament\Shared\Fields\MoneyInput;
use App\Filament\Shared\Vendors\VendorForm;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Baris item mengikuti PO. Diskon dan pajak dihitung saat disimpan. */
final class InvoiceForm
{
    public static function configure(Schema $schema, PurchaseOrder $order, ?Invoice $invoice = null): Schema
    {
        $sources = app(InvoiceSources::class);
        $terms = $sources->terms($order, $invoice?->id);
        $hasQuantities = $sources->allowsQuantities($order);
        $billable = $sources->billable($order, $invoice?->id);
        $isTaxed = Money::of($order->tax_total)->compare(Money::zero()) > 0;

        return $schema->columns(1)->components([
            Hidden::make('lock_version'),
            Section::make(__('Invoice'))->columns(2)->schema([
                TextEntry::make('order')->label(__('PO'))->state($order->number),
                Select::make('contract_term_id')->label(__('Termin'))->live()->visible($terms->isNotEmpty())->required(! $hasQuantities)->placeholder($hasQuantities ? __('Tidak per termin') : __('Pilih termin'))
                    ->options($terms->toBase()->mapWithKeys(fn (ContractTerm $term): array => [$term->id => "{$term->name} (".Quantity::format($term->percentage).'%)'])->all())
                    ->helperText(__('Jumlahnya mengikuti BAST termin tersebut.')),
                TextInput::make('vendor_invoice_number')->label(__('Nomor invoice'))->required()->maxLength(100),
                DatePicker::make('invoice_date')->label(__('Tanggal invoice'))->required()->maxDate(Invoice::today()),
                TextInput::make('tax_invoice_number')->label(__('Nomor faktur pajak'))->maxLength(50)->visible($isTaxed)->helperText(__('Wajib sebelum diajukan.')),
                Textarea::make('note')->label(__('Catatan'))->rows(2)->maxLength(5000)->columnSpanFull(),
                self::upload('file', InvoiceFileKind::Document, $invoice),
                ...($isTaxed ? [self::upload('tax_file', InvoiceFileKind::TaxInvoice, $invoice)] : []),
            ]),
            Section::make(__('Item yang ditagih'))->description(__('Isi 0 untuk item yang tidak ditagih sekarang. Diskon dan pajak mengikuti PO dan dihitung saat disimpan.'))
                ->visible(fn (Get $get): bool => $hasQuantities && blank($get('contract_term_id')))
                ->schema($order->items()->with('unit')->get()->toBase()->map(fn (PurchaseOrderItem $item): Grid => Grid::make(['default' => 1, 'md' => 4])->statePath("lines.{$item->id}")->schema([
                    TextEntry::make('description')->label(__('Uraian'))->state($item->description)->columnSpan(['md' => 2]),
                    TextInput::make('quantity')->label(__('Jumlah (:unit)', ['unit' => $item->unit?->name]))->validationAttribute(__('Jumlah'))->required()->inputMode('decimal')->maxLength(20)->rule('regex:/^\d+([.,]\d{1,4})?$/')
                        ->dehydrateStateUsing(fn (?string $state): string => str_replace(',', '.', (string) $state))->helperText(__('Dapat ditagih :quantity', ['quantity' => Quantity::format($billable[$item->id])])),
                    MoneyInput::make('unit_price')->label(__('Harga satuan'))->required()->helperText(__('Harga PO :price', ['price' => Money::of($item->unit_price)->format()])),
                ]))->all()),
        ]);
    }

    /** @return array<string, mixed> */
    public static function defaults(PurchaseOrder $order): array
    {
        $sources = app(InvoiceSources::class);
        $billable = $sources->billable($order);
        $terms = $sources->terms($order);

        return [
            'invoice_date' => Invoice::today(), 'contract_term_id' => $sources->allowsQuantities($order) ? null : $terms->first()?->id,
            'lines' => $order->items()->get()->toBase()->mapWithKeys(fn (PurchaseOrderItem $item): array => [$item->id => ['quantity' => Quantity::format($billable[$item->id]), 'unit_price' => $item->unit_price]])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function fill(Invoice $invoice): array
    {
        $items = $invoice->items()->get()->keyBy('po_item_id');

        return [
            ...$invoice->only(['contract_term_id', 'vendor_invoice_number', 'tax_invoice_number', 'note', 'lock_version']), 'invoice_date' => $invoice->invoice_date->toDateString(),
            'lines' => PurchaseOrderItem::query()->where('purchase_order_id', $invoice->purchase_order_id)->get()->toBase()->mapWithKeys(fn (PurchaseOrderItem $line): array => [
                $line->id => ['quantity' => Quantity::format($items->get($line->id)->quantity ?? '0'), 'unit_price' => $items->get($line->id)->unit_price ?? $line->unit_price],
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function data(array $data): array
    {
        $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];

        // Kunci baris tetap ID itemnya, sehingga pesan galat Action jatuh ke isian yang tepat.
        return [...$data, 'lines' => array_combine(array_keys($lines), array_map(fn (int $id, array $row): array => ['id' => $id, ...$row], array_keys($lines), $lines))];
    }

    private static function upload(string $name, InvoiceFileKind $kind, ?Invoice $invoice): FileUpload
    {
        $current = $invoice?->file($kind);

        return VendorForm::upload($kind->label())->name($name)->statePath($name)->required(false)->columnSpan(1)
            ->hint($current === null ? null : __('Tersimpan: :name', ['name' => $current->original_name]))->helperText($current === null ? __('Wajib sebelum diajukan.') : __('Unggah hanya bila ingin mengganti.'));
    }
}
