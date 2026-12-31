<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Invoicing\Enums\InvoiceFileKind;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\InvoiceNotifier;
use App\Domain\Invoicing\InvoiceTotals;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;

class SubmitInvoice extends InvoiceAction
{
    public function __construct(private readonly InvoiceTotals $totals, private readonly DocumentNumberGenerator $numbers, private readonly InvoiceNotifier $notifier) {}

    public function execute(VendorUser $actor, Invoice $invoice): Invoice
    {
        $this->authorize($actor, 'update', $invoice);

        return $this->transact($actor, function () use ($invoice): Invoice {
            [$order, $invoice] = $this->lock($invoice, InvoiceStatus::Draft);

            if (! in_array($order->status, [OrderStatus::PartiallyReceived, OrderStatus::Received], true)) {
                throw new BusinessRuleException(__('PO ini berstatus :status, sehingga tidak dapat ditagih.', ['status' => $order->status->vendorLabel()]));
            }

            $problems = $this->problems($invoice);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            // Invoice lain mungkin diajukan atau ditolak setelah draft ini disimpan, jadi sisanya dihitung ulang.
            $items = $invoice->items()->get()->toBase();
            $this->totals->apply($invoice, $order, $items);
            $items->each(fn ($item) => $item->save());
            $this->totals->storeTaxes($invoice, $order->taxes()->orderBy('id')->get());

            $invoice->forceFill(['number' => $invoice->number ?? $this->numbers->next(DocumentType::Invoice), 'submitted_at' => now(), 'return_reason' => null, 'mismatch_reason' => null, 'verified_at' => null, 'verified_by' => null]);
            $this->transition($invoice, InvoiceStatus::Submitted, 'invoice.submitted');
            $this->notifier->submitted($invoice);

            return $invoice;
        });
    }

    /** @return list<string> */
    public function problems(Invoice $invoice): array
    {
        $invoice->load('files');
        $isTaxed = Money::of($invoice->tax_total)->compare(Money::zero()) > 0;

        return array_values(array_filter([
            $invoice->file(InvoiceFileKind::Document) === null ? __('Unggah berkas invoice.') : null,
            $isTaxed && blank($invoice->tax_invoice_number) ? __('Isi nomor faktur pajak.') : null,
            $isTaxed && $invoice->file(InvoiceFileKind::TaxInvoice) === null ? __('Unggah faktur pajak.') : null,
        ]));
    }
}
