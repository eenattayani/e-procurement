<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\InvoiceNotifier;
use App\Domain\Invoicing\Models\Invoice;
use App\Support\Audit\AuditContext;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** Menolak invoice. Vendor perlu membuat invoice baru dengan nomor lain. Bila sedang menunggu persetujuan, keputusannya lewat penyetuju. */
class RejectInvoice extends InvoiceAction
{
    public function __construct(private readonly AuditContext $context, private readonly InvoiceNotifier $notifier) {}

    public function execute(User $actor, Invoice $invoice, ?string $reason): Invoice
    {
        $this->authorize($actor, 'verify', $invoice);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:2000']], attributes: ['reason' => __('Alasan penolakan')])->validate();

        return $this->transact($actor, function () use ($invoice, $reason): Invoice {
            [, $invoice] = $this->lock($invoice, ...InvoiceStatus::inProcess());
            $this->ensureNoPendingApproval($invoice);

            return $this->finish($invoice, (string) $reason);
        });
    }

    public function fromApproval(ApprovalRequest $request, Invoice $invoice): void
    {
        $this->transact($this->context->actor(), function () use ($request, $invoice): void {
            [, $invoice] = $this->lock($invoice, ...InvoiceStatus::inProcess());
            $this->finish($invoice, (string) $request->steps()->whereNotNull('acted_at')->reorder('sequence', 'desc')->first()?->note);
        });
    }

    private function finish(Invoice $invoice, string $reason): Invoice
    {
        $invoice->forceFill(['return_reason' => $reason]);
        $this->transition($invoice, InvoiceStatus::Rejected, 'invoice.rejected', ['note' => $reason]);
        $this->notifier->vendor($invoice, TemplateCode::InvoiceRejected, ['alasan' => $reason]);

        return $invoice;
    }
}
