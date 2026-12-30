<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\OrderNotifier;
use App\Domain\Vendor\VendorEligibility;

/** Membuka versi yang disetujui di portal vendor dan mengirim emailnya beserta PDF. */
class SendPurchaseOrder extends OrderAction
{
    public function __construct(private readonly VendorEligibility $eligibility, private readonly OrderNotifier $notifier) {}

    public function execute(User $actor, PurchaseOrder $order): PurchaseOrder
    {
        $this->authorize($actor, 'manage', $order);

        return $this->transact($actor, function () use ($order): PurchaseOrder {
            $order = $this->lock($order, OrderStatus::Approved);
            $this->eligibility->ensureEligible($order->vendor()->firstOrFail());
            $version = $order->versions()->where('version', $order->version)->firstOrFail();
            $version->forceFill(['sent_at' => now()])->save();
            $order->forceFill(['sent_at' => $order->sent_at ?? now()]);
            $this->transition($order, OrderStatus::Sent, 'order.sent', ['note' => __('Versi :version', ['version' => $order->version])]);
            $this->notifier->sent($order, $version);

            return $order;
        });
    }
}
