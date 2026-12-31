<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Pemeriksaan kualitas. Yang tidak diterima baik dihitung ditolak dan wajib diberi alasan. */
class InspectReceipt extends ReceiptAction
{
    /** @param array<string, mixed> $data `items` merujuk ID item penerimaan */
    public function execute(User $actor, Receipt $receipt, array $data): Receipt
    {
        $this->authorize($actor, 'manage', $receipt);
        $rows = Validator::make($data, [
            'items' => ['required', 'array'], 'items.*.accepted' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999999'], 'items.*.nonconformity' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['items.*.accepted' => __('Diterima baik'), 'items.*.nonconformity' => __('Ketidaksesuaian')])->validate()['items'];

        return $this->transact($actor, function () use ($actor, $receipt, $rows): Receipt {
            [$order, $receipt] = $this->lock($actor, $receipt, ReceiptStatus::Draft);
            $items = $receipt->items()->get();
            $lines = $order->items()->with('unit')->get()->keyBy('id');
            $errors = [];

            foreach ($items as $item) {
                $row = $rows[$item->id] ?? throw new BusinessRuleException(__('Isi hasil pemeriksaan untuk setiap item.'));
                $line = $lines->get($item->po_item_id) ?? throw new BusinessRuleException(__('Ada item yang bukan bagian dari PO ini.'));
                $error = $this->problem($line, $item, (string) $row['accepted'], $receipt->contract_term_id !== null);

                if ($error !== null) {
                    $errors["items.{$item->id}.accepted"] = $error;

                    continue;
                }

                $rejected = Quantity::subtract($item->quantity_received, (string) $row['accepted']);

                if (Quantity::compare($rejected, '0') > 0 && blank($row['nonconformity'] ?? null)) {
                    $errors["items.{$item->id}.nonconformity"] = __('Jelaskan ketidaksesuaian ":item".', ['item' => $line->description]);
                }

                $item->forceFill(['quantity_accepted' => $row['accepted'], 'quantity_rejected' => $rejected, 'nonconformity' => $row['nonconformity'] ?? null]);
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $items->each(fn (ReceiptItem $item) => $item->save());
            $receipt->forceFill(['inspected_by' => $actor->id, 'inspected_at' => now()]);
            $this->transition($receipt, ReceiptStatus::Inspected, 'receipt.inspected');

            return $receipt;
        });
    }

    private function problem(PurchaseOrderItem $line, ReceiptItem $item, string $accepted, bool $isTerm): ?string
    {
        $remaining = Quantity::subtract($line->quantity, $line->received_quantity);

        return match (true) {
            Quantity::compare($accepted, $item->quantity_received) > 0 => __('":item" yang diterima baik tidak boleh melebihi yang datang.', ['item' => $line->description]),
            $isTerm && Quantity::compare($accepted, $item->quantity_received) !== 0 => __('Termin diterima penuh. Batalkan penerimaan ini bila pekerjaannya belum selesai.'),
            Quantity::compare($accepted, $remaining) > 0 => __('":item" yang diterima baik melebihi sisa PO :remaining.', ['item' => $line->description, 'remaining' => Quantity::format($remaining)]),
            default => $isTerm ? null : $this->decimalsProblem($line, $accepted, $remaining),
        };
    }
}
