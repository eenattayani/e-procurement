<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\OrderNotifier;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Support\Facades\Validator;

/** Vendor menyatakan sudah menerima dan menyanggupi versi PO yang sedang berlaku. */
class AcknowledgePurchaseOrder extends OrderAction
{
    public function __construct(private readonly OrderNotifier $notifier) {}

    public function execute(VendorUser $actor, PurchaseOrder $order, ?string $note = null): PurchaseOrder
    {
        $this->authorize($actor, 'acknowledge', $order);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:1000']], attributes: ['note' => __('Catatan')])->validate();

        return $this->transact($actor, function () use ($actor, $order, $note): PurchaseOrder {
            $order = $this->lock($order, OrderStatus::Sent);
            $order->forceFill(['acknowledged_at' => now(), 'acknowledged_by' => $actor->id, 'acknowledgement_note' => $note]);
            $this->transition($order, OrderStatus::Acknowledged, 'order.acknowledged', ['note' => $note]);
            $this->notifier->acknowledged($order);

            return $order;
        });
    }
}
