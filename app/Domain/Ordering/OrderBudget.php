<?php

namespace App\Domain\Ordering;

use App\Domain\Budget\BudgetLedger;
use App\Domain\Budget\Enums\BudgetEntryType;
use App\Domain\Budget\Models\Budget;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Collection;

/**
 * Memindahkan cadangan PR menjadi komitmen PO dalam satu mutasi per alokasi, dan membaliknya saat PO dibatalkan atau direvisi.
 * Item PR sudah dikunci pemanggil.
 */
class OrderBudget
{
    public function __construct(private readonly BudgetLedger $ledger) {}

    /**
     * Kekurangan dihitung setelah cadangan PR yang dilepas ikut diperhitungkan.
     *
     * @param  Collection<int, PurchaseRequisitionItem>  $prItems  Berindeks ID
     * @return list<string> Kosong berarti cukup
     */
    public function shortages(PurchaseOrder $order, Collection $prItems): array
    {
        $needs = [];

        foreach ($order->allocations()->get() as $allocation) {
            $extra = Money::of($allocation->amount)->subtract($this->reserveShare($allocation, $prItems));
            $needs[$allocation->budget_id] = ($needs[$allocation->budget_id] ?? Money::zero())->add($extra);
        }

        return $this->ledger->lock(array_keys($needs))
            ->filter(fn (Budget $budget): bool => $needs[$budget->id]->compare(Money::zero()) > 0 && $budget->available()->compare($needs[$budget->id]) < 0)
            ->map(fn (Budget $budget): string => $this->ledger->shortageMessage($budget, $budget->available(), $needs[$budget->id]))
            ->values()->all();
    }

    /** @param Collection<int, PurchaseRequisitionItem> $prItems */
    public function commit(PurchaseOrder $order, Collection $prItems): void
    {
        $allocations = $order->allocations()->orderBy('pr_item_id')->get();
        $this->ledger->lock($allocations->pluck('budget_id'));

        foreach ($allocations as $allocation) {
            $release = $this->reserveShare($allocation, $prItems);
            $amount = Money::of($allocation->amount);
            $this->ledger->post(
                $allocation->budget_id, BudgetEntryType::Commit, ['reserved' => Money::zero()->subtract($release), 'committed' => $amount], $order,
                "po_commit:{$order->id}:{$order->version}:{$allocation->id}", $allocation->id, $order->number, $order->is_over_budget,
            );
            $allocation->forceFill(['committed_amount' => $amount->amount, 'released_reserve_amount' => $release->amount])->save();
        }
    }

    public function release(PurchaseOrder $order, string $reason): void
    {
        $allocations = $order->allocations()->orderBy('pr_item_id')->get();
        $this->ledger->lock($allocations->pluck('budget_id'));

        foreach ($allocations as $allocation) {
            // Cadangan PR selalu kembali utuh, walau selisih harganya sempat dipakai dokumen lain.
            $this->ledger->post(
                $allocation->budget_id, BudgetEntryType::CommitRelease,
                ['reserved' => Money::of($allocation->released_reserve_amount), 'committed' => Money::zero()->subtract(Money::of($allocation->committed_amount))], $order,
                "po_commit_release:{$order->id}:{$order->version}:{$allocation->id}", $allocation->id, $reason, allowOverrun: true,
            );
            $allocation->forceFill(['committed_amount' => '0', 'released_reserve_amount' => '0'])->save();
        }
    }

    /** Penutupan PO melepas komitmen yang belum ditagih. Cadangan PR tidak dibuka lagi. */
    public function releaseRemaining(PurchaseOrder $order, string $reason): void
    {
        $allocations = $order->allocations()->where('committed_amount', '>', 0)->orderBy('id')->get();
        $this->ledger->lock($allocations->pluck('budget_id'));

        foreach ($allocations as $allocation) {
            $this->ledger->post(
                $allocation->budget_id, BudgetEntryType::CommitRelease, ['committed' => Money::zero()->subtract(Money::of($allocation->committed_amount))], $order,
                "po_close:{$order->id}:{$allocation->id}", $allocation->id, $reason, allowOverrun: true,
            );
            $allocation->forceFill(['committed_amount' => '0'])->save();
        }
    }

    /**
     * Cadangan yang dilepas sebanding dengan jumlah. Pesanan terakhir mengambil sisanya agar tidak ada selisih pembulatan.
     *
     * @param  Collection<int, PurchaseRequisitionItem>  $prItems
     */
    private function reserveShare(PurchaseOrderAllocation $allocation, Collection $prItems): Money
    {
        /** @var PurchaseRequisitionItem $item */
        $item = $prItems->get($allocation->pr_item_id);
        $reserved = Money::of($item->estimated_total);
        $released = Money::of((string) PurchaseOrderAllocation::query()->where('pr_item_id', $item->id)->lockForUpdate()->sum('released_reserve_amount'));

        return Quantity::compare(Quantity::add($item->ordered_quantity, $allocation->quantity), $item->quantity) >= 0
            ? $reserved->subtract($released)
            : $reserved->portion($allocation->quantity, $item->quantity);
    }
}
