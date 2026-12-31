<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Actions\SyncOrderReceipt;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Domain\Receiving\Models\ReceiptReturn;
use App\Domain\Receiving\ReceiptNotifier;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Mengembalikan barang yang semula diterima baik. Jumlah yang dapat ditagih ikut berkurang dan vendor dapat mengirim penggantinya.
 * Retur setelah ditagih tidak mengubah invoice, karena nota kredit tidak termasuk versi ini (K-20).
 */
class ReturnReceivedItem extends ReceiptAction
{
    public function __construct(private readonly SyncOrderReceipt $syncOrder, private readonly ReceiptNotifier $notifier, private readonly Settings $settings) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, ReceiptItem $item, array $data): ReceiptReturn
    {
        $receipt = $item->receipt()->firstOrFail();
        $this->authorize($actor, 'manage', $receipt);
        $validated = Validator::make($data, [
            'quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:99999999999'], 'reason' => ['required', 'string', 'max:1000'],
            'returned_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$receipt->received_at->toDateString(), 'before_or_equal:'.now($this->settings->timezone())->toDateString()],
        ], attributes: ['quantity' => __('Jumlah'), 'reason' => __('Alasan'), 'returned_at' => __('Tanggal retur')])->validate();

        return $this->transact($actor, function () use ($actor, $receipt, $item, $validated): ReceiptReturn {
            [$order, $receipt] = $this->lock($actor, $receipt, ReceiptStatus::Posted);

            if ($receipt->contract_term_id !== null) {
                throw new BusinessRuleException(__('Progres jasa per termin tidak dapat diretur. Batalkan penerimaannya bila belum ditagih.'));
            }

            $line = $order->items()->with('unit')->lockForUpdate()->findOrFail($item->po_item_id);
            $item = $receipt->items()->lockForUpdate()->findOrFail($item->id);
            $quantity = Quantity::add((string) $validated['quantity'], '0');

            if (Quantity::compare($quantity, $item->kept()) > 0) {
                throw ValidationException::withMessages(['quantity' => __('Jumlah retur melebihi yang diterima baik, yaitu :kept.', ['kept' => Quantity::format($item->kept())])]);
            }

            $problem = $this->decimalsProblem($line, $quantity, $item->kept());

            if ($problem !== null) {
                throw ValidationException::withMessages(['quantity' => $problem]);
            }

            $return = (new ReceiptReturn)->forceFill(['receipt_item_id' => $item->id, 'quantity' => $quantity, 'reason' => $validated['reason'], 'returned_at' => $validated['returned_at'], 'recorded_by' => $actor->id]);
            $return->save();
            $item->forceFill(['quantity_returned' => Quantity::add($item->quantity_returned, $quantity)])->save();
            $line->forceFill(['received_quantity' => Quantity::subtract($line->received_quantity, $quantity)])->save();
            $summary = "{$line->description}: ".Quantity::format($quantity)." {$line->unit?->name}. {$validated['reason']}";
            Audit::record('receipt.returned', $receipt, properties: ['note' => $summary]);
            $this->syncOrder->execute($order, (string) $receipt->number);
            $this->notifier->vendor($receipt, TemplateCode::ReceiptReturned, ['rincian' => $summary]);

            return $return;
        });
    }
}
