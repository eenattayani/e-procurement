<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Ordering\OrderBudget;
use App\Domain\Ordering\OrderNotifier;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/**
 * Menutup PO yang tidak akan dikirim lagi. Sisa komitmen anggaran dilepas, dan jumlah yang tidak dikirim tidak kembali ke PR.
 * PO yang semua barangnya ditolak atau diretur kembali berstatus dikonfirmasi, tetapi tidak boleh dibatalkan (PRD M10), sehingga ditutup di sini.
 */
class ClosePurchaseOrder extends OrderAction
{
    public function __construct(private readonly OrderBudget $budget, private readonly OrderNotifier $notifier) {}

    public function execute(User $actor, PurchaseOrder $order, ?string $reason): PurchaseOrder
    {
        $this->authorize($actor, 'manage', $order);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan penutupan')])->validate();

        return $this->transact($actor, function () use ($order, $reason): PurchaseOrder {
            $order = $this->lock($order, OrderStatus::Acknowledged, OrderStatus::PartiallyReceived, OrderStatus::Received);

            if (! $this->isClosable($order)) {
                throw new BusinessRuleException(__('PO ini belum memiliki penerimaan. Batalkan PO agar jumlahnya kembali ke PR.'));
            }

            $problems = $this->problems($order);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $this->budget->releaseRemaining($order, (string) $reason);
            $this->transition($order, OrderStatus::Closed, 'order.closed', ['note' => $reason]);
            $this->notifier->vendor($order, TemplateCode::OrderClosed, ['alasan' => (string) $reason]);

            return $order;
        });
    }

    /** Sudah pernah ada penerimaan yang disahkan, walau barangnya kemudian ditolak atau diretur seluruhnya. */
    public function isClosable(PurchaseOrder $order): bool
    {
        return in_array($order->status, [OrderStatus::PartiallyReceived, OrderStatus::Received], true)
            || ($order->status === OrderStatus::Acknowledged && $order->receipts()->where('status', ReceiptStatus::Posted)->exists());
    }

    /** @return list<string> */
    public function problems(PurchaseOrder $order): array
    {
        $receipts = $order->receipts()->whereIn('status', [ReceiptStatus::Draft, ReceiptStatus::Inspected])->pluck('number');
        $invoices = Invoice::query()->where('purchase_order_id', $order->id)->whereIn('status', InvoiceStatus::inProcess())->orderBy('id')->pluck('number');
        $unbilled = $order->items()->get()->filter(fn (PurchaseOrderItem $item): bool => Quantity::compare($item->received_quantity, $item->invoiced_quantity) > 0)->pluck('description');

        return array_values(array_filter([
            $receipts->isEmpty() ? null : __('Penerimaan belum selesai: :numbers.', ['numbers' => $receipts->implode(', ')]),
            $invoices->isEmpty() ? null : __('Invoice belum diputuskan: :numbers.', ['numbers' => $invoices->implode(', ')]),
            $unbilled->isEmpty() ? null : __('Sudah diterima tetapi belum ditagih: :items.', ['items' => $unbilled->implode(', ')]),
        ]));
    }
}
