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

/** Membuka versi baru sebagai draft. Komitmen versi lama dilepas, dan versi barunya melewati approval lagi. */
class RevisePurchaseOrder extends OrderAction
{
    public function __construct(private readonly OrderReversal $reversal, private readonly SyncRequisitionProgress $progress, private readonly OrderNotifier $notifier) {}

    public function execute(User $actor, PurchaseOrder $order, ?string $reason): PurchaseOrder
    {
        $this->authorize($actor, 'manage', $order);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan revisi')])->validate();

        return $this->transact($actor, function () use ($order, $reason): PurchaseOrder {
            $order = $this->lock($order, OrderStatus::Approved, OrderStatus::Sent, OrderStatus::Acknowledged);
            $this->reversal->ensureNoReceipts($order);
            $wasSent = $order->status !== OrderStatus::Approved;
            $prItems = $this->reversal->reverse($order, (string) $reason);

            $order->forceFill([
                'version' => $order->version + 1, 'revision_reason' => $reason, 'is_over_budget' => false, 'approved_at' => null,
                'acknowledged_at' => null, 'acknowledged_by' => null, 'acknowledgement_note' => null,
            ]);
            $this->transition($order, OrderStatus::Draft, 'order.revised', ['note' => $reason]);
            $this->progress->execute($prItems, $order->number);

            if ($wasSent) {
                $this->notifier->vendor($order, TemplateCode::OrderRevising, ['alasan' => (string) $reason]);
            }

            return $order;
        });
    }
}
