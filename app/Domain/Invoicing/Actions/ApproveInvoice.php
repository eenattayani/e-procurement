<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\InvoiceBudget;
use App\Domain\Invoicing\InvoiceMatching;
use App\Domain\Invoicing\InvoiceNotifier;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use Carbon\CarbonImmutable;

/** Dijalankan mesin approval setelah tingkat terakhir setuju. Pencocokan dan anggaran diperiksa lagi. */
class ApproveInvoice extends InvoiceAction
{
    public function __construct(
        private readonly AuditContext $context,
        private readonly InvoiceMatching $matching,
        private readonly InvoiceBudget $budget,
        private readonly InvoiceNotifier $notifier,
        private readonly Settings $settings,
    ) {}

    public function execute(ApprovalRequest $request, Invoice $invoice): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($invoice)) {
            throw new BusinessRuleException(__('Invoice belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($invoice): void {
            [$order, $invoice] = $this->lock($invoice, InvoiceStatus::Verification, InvoiceStatus::Mismatch);
            $lines = $order->items()->lockForUpdate()->get()->keyBy('id');

            if ($this->matching->hasWorsened($invoice, $order)) {
                throw new BusinessRuleException(__('Penerimaan berubah setelah invoice ini diajukan. Minta Finance mencocokkan ulang.'));
            }

            foreach ($invoice->items()->get() as $item) {
                /** @var PurchaseOrderItem $line */
                $line = $lines[$item->po_item_id];
                $line->forceFill(['invoiced_quantity' => Quantity::add($line->invoiced_quantity, $item->quantity)])->save();
            }

            $this->budget->realize($invoice, $order);
            $invoice->forceFill(['approved_at' => now(), 'due_at' => $this->dueDate($invoice, $order->paymentTerm()->first()->due_days ?? 0)]);
            $this->transition($invoice, InvoiceStatus::Approved, 'invoice.approved');
            $this->notifier->vendor($invoice, TemplateCode::InvoiceApproved, ['dibayar' => Money::of($invoice->payable)->format(), 'tempo' => (string) $invoice->due_at?->format('d/m/Y')]);
        });
    }

    private function dueDate(Invoice $invoice, int $days): CarbonImmutable
    {
        $start = $this->settings->string('invoice.due_basis') === 'invoice_date'
            ? $invoice->invoice_date
            : CarbonImmutable::parse(($invoice->submitted_at ?? now())->timezone($this->settings->timezone())->toDateString());

        return $start->addDays($days);
    }
}
