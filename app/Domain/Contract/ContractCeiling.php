<?php

namespace App\Domain\Contract;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Money;

/** Total PO, termasuk draft, tidak pernah melebihi nilai kontrak beserta addendumnya (M11). */
class ContractCeiling
{
    public function __construct(private readonly Modules $modules) {}

    /** Membaca dengan kunci, karena potret REPEATABLE READ dapat melewatkan PO yang baru saja disimpan orang lain. */
    public function ordered(Contract $contract, ?int $exceptOrderId = null): Money
    {
        $orders = PurchaseOrder::query()->where('contract_id', $contract->id)->where('status', '!=', OrderStatus::Cancelled)
            ->when($exceptOrderId, fn ($query) => $query->whereKeyNot($exceptOrderId))->lockForUpdate()->get(['id', 'total', 'status']);
        [$closed, $running] = $orders->partition(fn (PurchaseOrder $order): bool => $order->status === OrderStatus::Closed);

        // PO yang ditutup hanya memakai nilai yang sudah ditagih.
        return $running->reduce(fn (Money $sum, PurchaseOrder $order): Money => $sum->add(Money::of($order->total)), Money::zero())
            ->add(Money::of((string) Invoice::query()->whereIn('purchase_order_id', $closed->pluck('id'))->whereNotNull('approved_at')->sum('total')));
    }

    public function remaining(Contract $contract, ?int $exceptOrderId = null): Money
    {
        return Money::of($contract->current_value)->subtract($this->ordered($contract, $exceptOrderId));
    }

    /** Kontrak dikunci sebelum PO, sehingga dua PO pada kontrak yang sama disimpan bergantian. */
    public function lock(?int $contractId): void
    {
        if ($contractId !== null && $this->modules->isEnabled(Module::Contract)) {
            Contract::query()->whereKey($contractId)->lockForUpdate()->first();
        }
    }

    /** Dipanggil di dalam transaksi PO. Tanpa modul Kontrak, PO berjalan sendiri. */
    public function ensureAllowed(PurchaseOrder $order): void
    {
        if ($order->contract_id === null || ! $this->modules->isEnabled(Module::Contract)) {
            return;
        }

        $contract = Contract::query()->lockForUpdate()->findOrFail($order->contract_id);

        if ($contract->vendor_id !== $order->vendor_id) {
            throw new BusinessRuleException(__('Kontrak :number milik vendor lain.', ['number' => $contract->number]));
        }

        if ($contract->award_id !== null && $contract->award_id !== $order->award_id) {
            throw new BusinessRuleException(__('Kontrak :number dibuat untuk pemenang lain. PO harus berasal dari pemenang yang sama.', ['number' => $contract->number]));
        }

        if ($contract->status !== ContractStatus::Active || $contract->isPastEnd()) {
            throw new BusinessRuleException(__('Kontrak :number tidak aktif atau sudah lewat masa berlakunya.', ['number' => $contract->number]));
        }

        $remaining = $this->remaining($contract, $order->id);

        if (Money::of($order->total)->compare($remaining) > 0) {
            throw new BusinessRuleException(__('Total PO :total melebihi sisa nilai kontrak :number sebesar :remaining. Kurangi pesanan atau buat addendum.', [
                'total' => Money::of($order->total)->format(), 'number' => $contract->number, 'remaining' => $remaining->format(),
            ]));
        }
    }
}
