<?php

namespace Tests;

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Actions\MatchInvoice;
use App\Domain\Invoicing\Actions\RecordInvoicePayment;
use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoicePayment;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Vendor\Actions\ReviewVendorBankAccount;
use App\Domain\Vendor\Actions\SubmitVendorBankAccount;
use App\Domain\Vendor\Models\VendorUser;

/** Tagihan atas PO dari Depot: vendor mengajukan, Finance memeriksa, menyetujui, dan membayar. */
final class Billing
{
    public User $finance;

    public VendorUser $vendor;

    public function __construct(public Depot $depot)
    {
        $this->finance = $depot->market->office->finance;
        $this->vendor = $depot->vendor;
    }

    public static function tax(string $kind = 'addition', string $rate = '12', int $numerator = 11, int $denominator = 12): Tax
    {
        return Tax::query()->create([
            'code' => fake()->unique()->bothify('PJK-####'), 'name' => $kind === 'addition' ? 'PPN' : 'PPh 23', 'kind' => $kind, 'rate' => $rate, 'base_numerator' => $numerator, 'base_denominator' => $denominator, 'valid_from' => '2020-01-01',
        ]);
    }

    /**
     * @param  list<string>  $quantities  Berurutan menurut item PO
     * @param  list<string>|null  $prices
     * @param  array<string, mixed>  $overrides
     */
    public function data(PurchaseOrder $order, array $quantities, ?array $prices = null, array $overrides = []): array
    {
        return [
            'vendor_invoice_number' => fake()->unique()->bothify('INV-####-??'), 'invoice_date' => Invoice::today(), 'tax_invoice_number' => '010.000-26.00000001', 'file' => pdfUpload('invoice.pdf'), 'tax_file' => pdfUpload('faktur.pdf'),
            'lines' => $order->items()->get()->values()->map(fn ($item, int $index): array => ['id' => $item->id, 'quantity' => $quantities[$index] ?? '0', 'unit_price' => $prices[$index] ?? $item->unit_price])->all(), ...$overrides,
        ];
    }

    /**
     * @param  list<string>  $quantities
     * @param  list<string>|null  $prices
     */
    public function draft(PurchaseOrder $order, array $quantities = ['10', '4'], ?array $prices = null, array $overrides = []): Invoice
    {
        return app(SaveInvoice::class)->execute($this->vendor, $this->data($order, $quantities, $prices, $overrides), $order);
    }

    /**
     * @param  list<string>  $quantities
     * @param  list<string>|null  $prices
     */
    public function submitted(PurchaseOrder $order, array $quantities = ['10', '4'], ?array $prices = null, array $overrides = []): Invoice
    {
        return app(SubmitInvoice::class)->execute($this->vendor, $this->draft($order, $quantities, $prices, $overrides));
    }

    public function matched(Invoice $invoice): Invoice
    {
        return app(MatchInvoice::class)->execute($this->finance, $invoice);
    }

    /** @param array<string, mixed> $data */
    public function requested(Invoice $invoice, array $data = []): Invoice
    {
        return app(SubmitInvoiceApproval::class)->execute($this->finance, $this->matched($invoice), $data);
    }

    /** @param array<string, mixed> $data */
    public function approved(Invoice $invoice, array $data = []): Invoice
    {
        $invoice = $this->requested($invoice, $data);
        decide($this->finance, $invoice);

        if ($invoice->pendingApproval() !== null) {
            decide($this->depot->market->office->manager, $invoice);
        }

        return $invoice->refresh();
    }

    public function verifiedBank(): void
    {
        $account = app(SubmitVendorBankAccount::class)->execute($this->vendor, $this->vendor->vendor, bankData());
        app(ReviewVendorBankAccount::class)->execute($this->finance, $account, true);
    }

    /** @param array<string, mixed> $overrides */
    public function pay(Invoice $invoice, string $amount, array $overrides = []): InvoicePayment
    {
        return app(RecordInvoicePayment::class)->execute($this->finance, $invoice, ['amount' => $amount, 'paid_at' => Invoice::today(), 'reference' => fake()->unique()->bothify('TRF-####??'), 'file' => pdfUpload('bukti.pdf'), ...$overrides]);
    }
}
