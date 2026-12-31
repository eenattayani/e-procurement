<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\OrderBudget;

/** Menutup PO yang sudah diterima penuh, ditagih penuh, dan lunas. Dipanggil setelah pembayaran, dengan PO terkunci. */
class CloseSettledOrder extends OrderAction
{
    public function __construct(private readonly ClosePurchaseOrder $close, private readonly OrderBudget $budget) {}

    public function execute(User $actor, PurchaseOrder $order): void
    {
        $this->transact($actor, function () use ($order): void {
            $hasUnpaid = Invoice::query()->where('purchase_order_id', $order->id)->whereIn('status', InvoiceStatus::payable())->exists();

            if ($order->status !== OrderStatus::Received || $hasUnpaid || $this->close->problems($order) !== []) {
                return;
            }

            $note = __('Diterima penuh dan lunas');
            $this->budget->releaseRemaining($order, $note);
            $this->transition($order, OrderStatus::Closed, 'order.closed', ['note' => $note]);
        });
    }
}
