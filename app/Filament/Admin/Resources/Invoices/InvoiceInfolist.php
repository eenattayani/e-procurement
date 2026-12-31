<?php

namespace App\Filament\Admin\Resources\Invoices;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Shared\Display;
use App\Filament\Shared\InvoiceSections;
use App\Filament\Shared\ReceiptSections;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

final class InvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var Invoice $invoice */
        $invoice = $schema->getRecord();
        $order = $invoice->purchaseOrder()->firstOrFail();

        return $schema->columns(1)->components([
            ...self::notices($invoice),
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor')),
                Display::badgeEntry('status'),
                TextEntry::make('vendor.name')->label(__('Vendor')),
                TextEntry::make('purchaseOrder.number')->label(__('PO'))->color('primary')->url(Gate::allows('view', $order) ? PurchaseOrderResource::getUrl('view', ['record' => $order]) : null),
                TextEntry::make('vendor_invoice_number')->label(__('Nomor invoice vendor')),
                TextEntry::make('invoice_date')->label(__('Tanggal invoice'))->date('d/m/Y', 'UTC'),
                TextEntry::make('tax_invoice_number')->label(__('Nomor faktur pajak'))->placeholder('-'),
                TextEntry::make('term.name')->label(__('Termin'))->visible($invoice->contract_term_id !== null),
                TextEntry::make('submitted_at')->label(__('Diajukan'))->dateTime('d/m/Y H:i')->helperText($invoice->creator?->name),
                TextEntry::make('verifier.name')->label(__('Diperiksa oleh'))->placeholder(__('Belum')),
                TextEntry::make('due_at')->label(__('Jatuh tempo'))->date('d/m/Y', 'UTC')->placeholder(__('Setelah disetujui'))->color($invoice->isOverdue() ? 'danger' : null)->helperText($invoice->isOverdue() ? __('Lewat jatuh tempo') : null),
                Display::files('file_links', fn (Invoice $record) => $record->files()->orderBy('id')->get()),
                TextEntry::make('note')->label(__('Catatan vendor'))->placeholder('-')->columnSpanFull(),
            ]),
            InvoiceSections::items($invoice, false),
            InvoiceSections::totals($invoice),
            InvoiceSections::payments($invoice, false),
            ReceiptSections::forOrder($order, false)->collapsible(),
            ApprovalSections::steps($invoice),
            ApprovalSections::timeline($invoice, ['invoice', 'approval']),
        ]);
    }

    /** @return list<Callout> */
    private static function notices(Invoice $invoice): array
    {
        return match ($invoice->status) {
            InvoiceStatus::Submitted => [Callout::make(__('Menunggu verifikasi'))->info()->description(__('Periksa berkasnya, lalu cocokkan dengan PO dan penerimaan.'))],
            InvoiceStatus::Mismatch => [Callout::make(__('Tidak cocok dengan PO atau penerimaan'))->warning()->description($invoice->mismatch_reason === null
                ? __('Lihat selisih per baris. Kembalikan ke vendor, atau ajukan dengan alasan untuk disetujui Finance dan Procurement Manager.')
                : __('Tetap diajukan dengan alasan: :reason', ['reason' => $invoice->mismatch_reason]))],
            InvoiceStatus::Draft => [Callout::make(__('Dikembalikan ke vendor'))->warning()->description((string) $invoice->return_reason)],
            InvoiceStatus::Rejected => [Callout::make(__('Invoice ditolak'))->danger()->description((string) $invoice->return_reason)],
            default => [],
        };
    }
}
