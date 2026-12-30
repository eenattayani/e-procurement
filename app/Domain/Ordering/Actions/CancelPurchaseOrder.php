<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\OrderNotifier;
use App\Domain\Ordering\OrderReversal;
use App\Domain\Requisition\Actions\SyncRequisitionProgress;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** Membatalkan seluruh PO. Ditolak bila sudah ada penerimaan (M10). */
class CancelPurchaseOrder extends OrderAction
{
    public function __construct(private readonly OrderReversal $reversal, private readonly SyncRequisitionProgress $progress, private readonly OrderNotifier $notifier) {}

    public function execute(User $actor, PurchaseOrder $order, ?string $reason): PurchaseOrder
    {
        $this->authorize($actor, 'manage', $order);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan pembatalan')])->validate();

        return $this->transact($actor, function () use ($order, $reason): PurchaseOrder {
            $order = $this->lock($order);
            $this->reversal->ensureNoReceipts($order);
            $isCommitted = $order->status !== OrderStatus::Draft;
            $order->forceFill(['cancel_reason' => $reason]);
            $this->transition($order, OrderStatus::Cancelled, 'order.cancelled', ['note' => $reason]);
            $prItems = $isCommitted ? $this->reversal->reverse($order, (string) $reason) : $this->progress->lockAll($order->allocations()->pluck('pr_item_id'));
            $this->progress->execute($prItems, $order->number);

            if ($order->sent_at !== null) {
                $this->notifier->vendor($order, TemplateCode::OrderCancelled, ['alasan' => (string) $reason]);
            }

            return $order;
        });
    }
}
