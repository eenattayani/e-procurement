<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Approval\SegregationOfDuties;
use App\Domain\Contract\Models\Contract;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;

/** Urutan kunci: kontrak bila memakai termin, PO dan itemnya, lalu penerimaan. */
abstract class ReceiptAction extends Action
{
    /** Pembuat PO ditolak di setiap langkah, bukan hanya saat membuat penerimaan. */
    protected function lockOrder(User $actor, int $orderId): PurchaseOrder
    {
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);
        $duties = app(SegregationOfDuties::class);
        $duties->ensureMayReceive($actor, $order);
        $duties->excludeFromRunningInvoices($actor, $order);

        return $order;
    }

    /** @return array{PurchaseOrder, Receipt} */
    protected function lock(User $actor, Receipt $receipt, ReceiptStatus ...$allowed): array
    {
        if ($receipt->contract_term_id !== null) {
            Contract::query()->whereIn('id', $receipt->term()->select('contract_id'))->lockForUpdate()->first();
        }

        $order = $this->lockOrder($actor, $receipt->purchase_order_id);
        $receipt = Receipt::query()->lockForUpdate()->findOrFail($receipt->id);

        if ($allowed !== [] && ! in_array($receipt->status, $allowed, true)) {
            throw new BusinessRuleException(__('Aksi ini tidak tersedia untuk penerimaan berstatus :status.', ['status' => $receipt->status->label()]));
        }

        // Penerimaan yang sudah ada selalu melewati kunci ini, termasuk pemeriksaan yang kemudian diulang dan pembatalan.
        app(DocumentContributors::class)->record($actor, $receipt);

        return [$order, $receipt];
    }

    /** Jumlah pecahan hanya diterima bila tepat menghabiskan $whole, misalnya sisa PO yang semula diterima per termin. */
    protected function decimalsProblem(PurchaseOrderItem $line, string $quantity, string $whole): ?string
    {
        $places = $line->unit->decimal_places ?? 4;

        return strlen(rtrim(explode('.', $quantity)[1] ?? '', '0')) <= $places || Quantity::compare($quantity, $whole) === 0
            ? null
            : __('Jumlah ":item" menerima paling banyak :places angka desimal.', ['item' => $line->description, 'places' => $places]);
    }

    /** @param array<string, mixed> $properties */
    protected function transition(Receipt $receipt, ReceiptStatus $to, string $event, array $properties = []): void
    {
        $from = $receipt->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status penerimaan tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $this->applyStatus($receipt, $from, $to, $event, $properties);
    }
}
