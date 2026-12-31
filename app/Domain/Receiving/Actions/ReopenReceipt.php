<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;

/** Koreksi sebelum disahkan. Hasil pemeriksaan diisi ulang. */
class ReopenReceipt extends ReceiptAction
{
    public function execute(User $actor, Receipt $receipt): Receipt
    {
        $this->authorize($actor, 'manage', $receipt);

        return $this->transact($actor, function () use ($actor, $receipt): Receipt {
            [, $receipt] = $this->lock($actor, $receipt, ReceiptStatus::Inspected);

            foreach ($receipt->items()->get() as $item) {
                $item->forceFill(['quantity_accepted' => $item->quantity_received, 'quantity_rejected' => '0', 'nonconformity' => null])->save();
            }

            $this->transition($receipt, ReceiptStatus::Draft, 'receipt.reopened');

            return $receipt;
        });
    }
}
