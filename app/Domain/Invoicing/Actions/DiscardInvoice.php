<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Menghapus draft yang belum pernah diajukan. Invoice yang sudah bernomor internal tetap tersimpan. */
class DiscardInvoice extends InvoiceAction
{
    public function execute(VendorUser $actor, Invoice $invoice): void
    {
        $this->authorize($actor, 'update', $invoice);

        $this->transact($actor, function () use ($invoice): void {
            [, $invoice] = $this->lock($invoice, InvoiceStatus::Draft);

            if ($invoice->number !== null) {
                throw new BusinessRuleException(__('Invoice yang sudah pernah diajukan tidak dapat dihapus. Perbaiki lalu ajukan lagi.'));
            }

            Audit::record('invoice.discarded', $invoice, ['vendor_invoice_number' => $invoice->vendor_invoice_number, 'total' => $invoice->total]);

            foreach ($invoice->files()->get() as $file) {
                $file->delete();
                DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
            }

            $invoice->taxes()->delete();
            $invoice->items()->delete();
            $invoice->delete();
        });
    }
}
