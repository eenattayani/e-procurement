<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

/** Urutan kunci: PO, PR dan itemnya, lalu anggaran. */
abstract class OrderAction extends Action
{
    protected function lock(PurchaseOrder $order, OrderStatus ...$allowed): PurchaseOrder
    {
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

        if ($allowed !== [] && ! in_array($order->status, $allowed, true)) {
            throw new BusinessRuleException(__('Aksi ini tidak tersedia untuk PO berstatus :status.', ['status' => $order->status->label()]));
        }

        return $order;
    }

    /** @param array<string, mixed> $properties */
    protected function transition(PurchaseOrder $order, OrderStatus $to, string $event, array $properties = []): void
    {
        $from = $order->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status PO tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $order->forceFill(['status' => $to])->save();
        Audit::record($event, $order, ['status' => $from->value], ['status' => $to->value], $properties);
    }
}
