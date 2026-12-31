<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Actions\SyncTermProgress;
use App\Domain\Ordering\Actions\SyncOrderReceipt;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\ReceiptNotifier;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** Penerimaan yang sudah disahkan hanya dapat dibatalkan selama jumlahnya belum ditagih. */
class CancelReceipt extends ReceiptAction
{
    public function __construct(private readonly SyncOrderReceipt $syncOrder, private readonly SyncTermProgress $syncTerms, private readonly ReceiptNotifier $notifier) {}

    public function execute(User $actor, Receipt $receipt, ?string $reason): Receipt
    {
        $this->authorize($actor, 'manage', $receipt);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan pembatalan')])->validate();

        return $this->transact($actor, function () use ($actor, $receipt, $reason): Receipt {
            [$order, $receipt] = $this->lock($actor, $receipt);
            $wasPosted = $receipt->status === ReceiptStatus::Posted;

            if ($wasPosted) {
                $this->reverse($order, $receipt);
            }

            $receipt->forceFill(['cancel_reason' => $reason]);
            $this->transition($receipt, ReceiptStatus::Cancelled, 'receipt.cancelled', ['note' => $reason]);

            if ($wasPosted) {
                $this->syncOrder->execute($order, (string) $receipt->number);
                $this->syncTerms->execute($receipt);
                $this->notifier->vendor($receipt, TemplateCode::ReceiptCancelled, ['alasan' => (string) $reason]);
            }

            return $receipt;
        });
    }

    private function reverse(PurchaseOrder $order, Receipt $receipt): void
    {
        if ($order->status === OrderStatus::Closed) {
            throw new BusinessRuleException(__('PO ini sudah ditutup.'));
        }

        $lines = $order->items()->lockForUpdate()->get()->keyBy('id');

        foreach ($receipt->items()->get() as $item) {
            $line = $lines->get($item->po_item_id) ?? throw new BusinessRuleException(__('Ada item yang bukan bagian dari PO ini.'));
            $left = Quantity::subtract($line->received_quantity, $item->kept());

            if (Quantity::compare($left, $line->invoiced_quantity) < 0) {
                throw new BusinessRuleException(__('":item" pada penerimaan ini sudah ditagih. Catat retur bila barangnya dikembalikan.', ['item' => $line->description]));
            }

            $line->forceFill(['received_quantity' => $left])->save();
        }
    }
}
