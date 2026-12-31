<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CancelApproval;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\InvoiceMatching;
use App\Domain\Invoicing\Models\Invoice;
use App\Support\Audit\Audit;

/** Mulai verifikasi, atau mencocokkan ulang setelah penerimaan berubah. Persetujuan yang sedang berjalan dibatalkan. */
class MatchInvoice extends InvoiceAction
{
    public function __construct(private readonly InvoiceMatching $matching, private readonly CancelApproval $cancelApproval) {}

    public function execute(User $actor, Invoice $invoice): Invoice
    {
        $this->authorize($actor, 'verify', $invoice);

        return $this->transact($actor, function () use ($actor, $invoice): Invoice {
            [$order, $invoice] = $this->lock($invoice, ...InvoiceStatus::inProcess());
            $this->cancelApproval->execute($actor, $invoice);
            $target = $this->matching->run($invoice, $order) ? InvoiceStatus::Verification : InvoiceStatus::Mismatch;
            $invoice->forceFill(['verified_by' => $actor->id, 'verified_at' => now(), 'mismatch_reason' => null]);
            $event = $target === InvoiceStatus::Verification ? 'invoice.matched' : 'invoice.mismatched';

            if ($invoice->status === $target) {
                $invoice->save();
                Audit::record($event, $invoice);
            } else {
                $this->transition($invoice, $target, $event);
            }

            return $invoice;
        });
    }
}
