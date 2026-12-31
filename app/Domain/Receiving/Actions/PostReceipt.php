<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Actions\SyncTermProgress;
use App\Domain\Ordering\Actions\SyncOrderReceipt;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\ReceiptMinutes;
use App\Domain\Receiving\ReceiptNotifier;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;
use App\Support\Templates\TemplateCode;

/** Mengesahkan penerimaan: menambah jumlah diterima pada PO, membuat BAST, dan memberi tahu vendor. */
class PostReceipt extends ReceiptAction
{
    public function __construct(
        private readonly SyncOrderReceipt $syncOrder,
        private readonly SyncTermProgress $syncTerms,
        private readonly ReceiptMinutes $minutes,
        private readonly ReceiptNotifier $notifier,
    ) {}

    public function execute(User $actor, Receipt $receipt): Receipt
    {
        $this->authorize($actor, 'manage', $receipt);

        return $this->transact($actor, function () use ($actor, $receipt): Receipt {
            [$order, $receipt] = $this->lock($actor, $receipt, ReceiptStatus::Inspected);

            if (! in_array($order->status, [OrderStatus::Acknowledged, OrderStatus::PartiallyReceived], true)) {
                throw new BusinessRuleException(__('PO ini berstatus :status, sehingga tidak dapat menerima barang lagi.', ['status' => $order->status->label()]));
            }

            $lines = $order->items()->lockForUpdate()->get()->keyBy('id');

            foreach ($receipt->items()->get() as $item) {
                $line = $lines->get($item->po_item_id) ?? throw new BusinessRuleException(__('Ada item yang bukan bagian dari PO ini.'));
                $total = Quantity::add($line->received_quantity, $item->quantity_accepted);

                // Penerimaan lain mungkin disahkan lebih dulu setelah pemeriksaan ini.
                if (Quantity::compare($total, $line->quantity) > 0) {
                    throw new BusinessRuleException(__('":item" yang diterima baik melebihi sisa PO :remaining.', [
                        'item' => $line->description, 'remaining' => Quantity::format(Quantity::subtract($line->quantity, $line->received_quantity)),
                    ]));
                }

                $line->forceFill(['received_quantity' => $total])->save();
            }

            $receipt->forceFill(['posted_by' => $actor->id, 'posted_at' => now()]);
            $this->transition($receipt, ReceiptStatus::Posted, 'receipt.posted');
            $this->syncOrder->execute($order, (string) $receipt->number);
            $this->syncTerms->execute($receipt);
            $this->minutes->create($actor, $receipt);
            $this->notifier->vendor($receipt, TemplateCode::ReceiptPosted);

            return $receipt;
        });
    }
}
