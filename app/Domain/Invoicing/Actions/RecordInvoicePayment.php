<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\InvoiceNotifier;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoicePayment;
use App\Domain\Ordering\Actions\CloseSettledOrder;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use App\Support\Money\Money;
use App\Support\Templates\TemplateCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Mencatat pembayaran yang sudah dilakukan di bank, sebagian atau penuh, beserta buktinya. */
class RecordInvoicePayment extends InvoiceAction
{
    public function __construct(private readonly StorePrivateFile $files, private readonly InvoiceNotifier $notifier, private readonly CloseSettledOrder $closer) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, Invoice $invoice, array $data): InvoicePayment
    {
        $this->authorize($actor, 'pay', $invoice);
        $validated = Validator::make($data, [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999999'], 'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Invoice::today()], 'reference' => ['required', 'string', 'max:100'],
        ], attributes: ['amount' => __('Nominal'), 'paid_at' => __('Tanggal bayar'), 'reference' => __('Nomor referensi')])->validate();

        if (! ($data['file'] ?? null) instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('Unggah bukti bayar.')]);
        }

        return $this->transact($actor, function () use ($actor, $invoice, $validated, $data): InvoicePayment {
            [$order, $invoice] = $this->lock($invoice, ...InvoiceStatus::payable());
            $amount = Money::of((string) $validated['amount']);

            if ($amount->compare($invoice->outstanding()) > 0) {
                throw ValidationException::withMessages(['amount' => __('Nominal melebihi sisa tagihan :amount.', ['amount' => $invoice->outstanding()->format()])]);
            }

            if ($invoice->payments()->where('reference', $validated['reference'])->exists()) {
                throw ValidationException::withMessages(['reference' => __('Nomor referensi ini sudah dicatat untuk invoice ini.')]);
            }

            $account = VendorBankAccount::query()->where(['vendor_id' => $invoice->vendor_id, 'status' => ReviewStatus::Verified])->latest('verified_at')->latest('id')->first()
                ?? throw new BusinessRuleException(__('Vendor belum memiliki rekening yang terverifikasi. Verifikasi rekeningnya di halaman vendor lebih dulu.'));
            $payment = (new InvoicePayment)->forceFill(['invoice_id' => $invoice->id, ...$validated, 'amount' => $amount->amount, 'bank_account_id' => $account->id, 'recorded_by' => $actor->id]);
            $payment->save();
            $this->files->execute($actor, $data['file'], 'payment_proof', $payment);

            $invoice->forceFill(['paid_total' => Money::of($invoice->paid_total)->add($amount)->amount]);
            $target = $invoice->outstanding()->equals(Money::zero()) ? InvoiceStatus::Paid : InvoiceStatus::PartiallyPaid;
            $note = ['note' => __(':amount, referensi :reference', ['amount' => $amount->format(), 'reference' => $validated['reference']])];

            if ($invoice->status === $target) {
                $invoice->save();
                Audit::record('invoice.payment_recorded', $invoice, properties: $note);
            } else {
                $this->transition($invoice, $target, $target === InvoiceStatus::Paid ? 'invoice.paid' : 'invoice.payment_recorded', $note);
            }

            $this->notifier->vendor($invoice, TemplateCode::InvoicePaid, ['dibayar' => $amount->format(), 'sisa' => $invoice->outstanding()->format(), 'referensi' => $validated['reference']]);
            $this->closer->execute($actor, $order);

            return $payment;
        });
    }
}
