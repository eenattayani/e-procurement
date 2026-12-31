<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

/** Urutan kunci: PO, invoice, item PO, lalu anggaran. */
abstract class InvoiceAction extends Action
{
    /** @return array{PurchaseOrder, Invoice} */
    protected function lock(Invoice $invoice, InvoiceStatus ...$allowed): array
    {
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($invoice->purchase_order_id);
        $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

        if ($allowed !== [] && ! in_array($invoice->status, $allowed, true)) {
            throw new BusinessRuleException(__('Aksi ini tidak tersedia untuk invoice berstatus :status.', ['status' => $invoice->status->label()]));
        }

        return [$order, $invoice];
    }

    protected function ensureNoPendingApproval(Invoice $invoice): void
    {
        if ($invoice->pendingApproval() !== null) {
            throw new BusinessRuleException(__('Invoice ini sedang menunggu persetujuan. Keputusannya ada pada penyetuju.'));
        }
    }

    /** @param array<string, mixed> $properties */
    protected function transition(Invoice $invoice, InvoiceStatus $to, string $event, array $properties = []): void
    {
        $from = $invoice->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status invoice tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $invoice->forceFill(['status' => $to])->save();
        Audit::record($event, $invoice, ['status' => $from->value], ['status' => $to->value], $properties);
    }
}
