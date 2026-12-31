<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Support\Audit\AuditContext;
use App\Support\Money\Quantity;

/** Menyamakan status PO dengan jumlah yang diterima baik. PO sudah dikunci pemanggil. PO yang ditutup tidak dibuka lagi. */
class SyncOrderReceipt extends OrderAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(PurchaseOrder $order, string $receiptNumber): void
    {
        $this->transact($this->context->actor(), function () use ($order, $receiptNumber): void {
            $items = $order->items()->get();
            $target = match (true) {
                $order->status === OrderStatus::Closed => OrderStatus::Closed,
                $items->every(fn (PurchaseOrderItem $item): bool => Quantity::compare($item->received_quantity, $item->quantity) >= 0) => OrderStatus::Received,
                $items->contains(fn (PurchaseOrderItem $item): bool => Quantity::compare($item->received_quantity, '0') > 0) => OrderStatus::PartiallyReceived,
                default => OrderStatus::Acknowledged,
            };

            if ($target !== $order->status) {
                $this->transition($order, $target, match ($target) {
                    OrderStatus::Received => 'order.received',
                    OrderStatus::PartiallyReceived => 'order.partially_received',
                    default => 'order.receipt_reverted',
                }, ['note' => $receiptNumber]);
            }
        });
    }
}
