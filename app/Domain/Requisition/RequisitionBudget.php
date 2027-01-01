<?php

namespace App\Domain\Requisition;

use App\Domain\Budget\BudgetLedger;
use App\Domain\Budget\Enums\BudgetEntryType;
use App\Domain\Budget\Models\Budget;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\Money\Money;

/** Pembebanan PR ke anggaran. Setiap baris dibukukan ke anggarannya sendiri. */
class RequisitionBudget
{
    public function __construct(private readonly BudgetLedger $ledger) {}

    /** @return list<string> Pesan kekurangan per anggaran. Kosong berarti cukup. */
    public function shortages(PurchaseRequisition $requisition): array
    {
        $needs = $this->needs($requisition);

        return $this->ledger->lock(array_keys($needs))
            ->filter(fn (Budget $budget): bool => $budget->available()->compare($needs[$budget->id]) < 0)
            ->map(fn (Budget $budget): string => $this->ledger->shortageMessage($budget, $budget->available(), $needs[$budget->id]))
            ->values()->all();
    }

    public function reserve(PurchaseRequisition $requisition): void
    {
        // Semua anggaran dikunci berurutan sebelum baris pertama dibukukan.
        $this->ledger->lock(array_keys($this->needs($requisition)));

        foreach ($requisition->items()->get() as $item) {
            $this->ledger->post(
                (int) $item->budget_id, BudgetEntryType::Reserve, ['reserved' => Money::of($item->estimated_total)], $requisition,
                "pr_reserve:{$requisition->id}:{$item->id}", $item->id, $requisition->number, $requisition->is_over_budget,
            );
        }
    }

    public function release(PurchaseRequisition $requisition, string $reason): void
    {
        $this->ledger->lock(array_keys($this->needs($requisition)));

        foreach ($requisition->items()->get() as $item) {
            $this->ledger->post(
                (int) $item->budget_id, BudgetEntryType::ReserveRelease, ['reserved' => Money::zero()->subtract($item->remainingEstimate())], $requisition,
                "pr_release:{$requisition->id}:{$item->id}", $item->id, $reason,
            );
        }
    }

    /** @param array<int, Money> $amounts Cadangan yang dilepas per item */
    public function releaseClosed(PurchaseRequisition $requisition, array $amounts, string $reason): void
    {
        $items = $requisition->items()->whereKey(array_keys($amounts))->get();
        $this->ledger->lock($items->pluck('budget_id'));

        foreach ($items as $item) {
            // Jumlah yang ditutup hanya bertambah, sehingga setiap penutupan punya kunci sendiri.
            $this->ledger->post(
                (int) $item->budget_id, BudgetEntryType::ReserveRelease, ['reserved' => Money::zero()->subtract($amounts[$item->id])], $requisition,
                "pr_close:{$requisition->id}:{$item->id}:{$item->closed_quantity}", $item->id, $reason,
            );
        }
    }

    /** @return array<int, Money> Kebutuhan per anggaran */
    private function needs(PurchaseRequisition $requisition): array
    {
        return $requisition->items()->whereNotNull('budget_id')->get()->toBase()->groupBy('budget_id')
            ->map(fn ($items): Money => $items->reduce(fn (Money $sum, PurchaseRequisitionItem $item): Money => $sum->add(Money::of($item->estimated_total)), Money::zero()))
            ->all();
    }
}
