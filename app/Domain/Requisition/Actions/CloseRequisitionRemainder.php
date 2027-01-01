<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\RequisitionBudget;
use App\Domain\Sourcing\Models\SourcingItemSource;
use App\Domain\Sourcing\SourcingAllocation;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/**
 * Menutup jumlah PR yang tidak jadi dipesan dan melepas cadangan anggarannya (K-173).
 * PR yang sebagian sudah dipesan menjadi dipesan. PR yang belum dipesan sama sekali, misalnya pemenangnya batal dipakai, menjadi dibatalkan.
 */
class CloseRequisitionRemainder extends RequisitionAction
{
    public function __construct(private readonly RequisitionBudget $budget, private readonly SourcingAllocation $sourcing) {}

    public function execute(User $actor, PurchaseRequisition $requisition, ?string $reason): PurchaseRequisition
    {
        $this->authorize($actor, 'closeRemainder', $requisition);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($requisition, $reason): PurchaseRequisition {
            $requisition = $this->lock($requisition);

            if (! $requisition->status->canCloseRemainder()) {
                throw new BusinessRuleException(__('PR berstatus :status tidak memiliki sisa yang dapat ditutup.', ['status' => $requisition->status->label()]));
            }

            $requisition->items()->lockForUpdate()->get();
            $problems = $this->problems($requisition);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $this->sourcing->releaseSettled($requisition, $reason);
            // Pengembalian dari paket dapat mengubah status dan jumlahnya.
            $requisition = $this->lock($requisition);

            if ($requisition->status === RequisitionStatus::Approved) {
                $this->transition($requisition, RequisitionStatus::Cancelled, 'requisition.cancelled', ['note' => $reason]);
                $this->budget->release($requisition, (string) $reason);

                return $requisition;
            }

            $amounts = [];

            foreach ($requisition->items()->lockForUpdate()->get() as $item) {
                $open = $item->openQuantity();

                if (Quantity::compare($open, '0') <= 0) {
                    continue;
                }

                $used = (string) PurchaseOrderAllocation::query()->where('pr_item_id', $item->id)->lockForUpdate()->sum('released_reserve_amount');
                $amounts[$item->id] = $item->remainingEstimate()->subtract(Money::of($used));
                $item->forceFill(['closed_quantity' => Quantity::add($item->closed_quantity, $open), 'closed_amount' => Money::of($item->closed_amount)->add($amounts[$item->id])->amount])->save();
            }

            $this->budget->releaseClosed($requisition, $amounts, (string) $reason);
            $this->transition($requisition, RequisitionStatus::Ordered, 'requisition.remainder_closed', ['note' => $reason]);

            return $requisition;
        });
    }

    /** @return list<string> Proses yang masih memegang sisa PR ini */
    public function problems(PurchaseRequisition $requisition): array
    {
        $items = $requisition->items()->pluck('id');
        $fromRequisition = fn (Builder $query) => $query->whereIn('pr_item_id', $items);
        $orders = PurchaseOrder::query()->whereNotIn('status', [OrderStatus::Cancelled, ...OrderStatus::committing()])->whereHas('items.allocations', $fromRequisition)->orderBy('id')->get()
            ->map(fn (PurchaseOrder $order): string => $order->number ?? __('draft PO #:id', ['id' => $order->id]));
        $packages = $this->sourcing->unsettledPackages($requisition)->pluck('number');
        $contracts = Contract::query()->whereNotIn('status', [ContractStatus::Completed, ContractStatus::Terminated, ContractStatus::Cancelled])
            ->whereHas('award.items', fn (Builder $lines) => $lines->whereIn('sourcing_item_id', SourcingItemSource::query()->whereIn('pr_item_id', $items)->select('sourcing_item_id')))->orderBy('id')->get()->map(fn (Contract $contract): string => $contract->number ?? $contract->title);

        return array_values(array_filter([
            $orders->isEmpty() ? null : __('PO belum disetujui: :numbers. Selesaikan atau batalkan lebih dulu.', ['numbers' => $orders->implode(', ')]),
            $packages->isEmpty() ? null : __('Pengadaan masih berjalan: :numbers.', ['numbers' => $packages->implode(', ')]),
            $contracts->isEmpty() ? null : __('Kontrak belum selesai: :numbers.', ['numbers' => $contracts->implode(', ')]),
        ]));
    }
}
