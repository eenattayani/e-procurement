<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Collection;

/**
 * Menurunkan status PR dari jumlah yang sedang diadakan dan sudah dipesan.
 * Dipanggil Action sourcing dan PO di dalam transaksinya, setelah PR dikunci lewat lockAll().
 */
class SyncRequisitionProgress extends RequisitionAction
{
    public function __construct(private readonly AuditContext $context) {}

    /**
     * Mengunci PR lalu itemnya dengan urutan tetap.
     *
     * @param  iterable<int>  $itemIds
     * @return Collection<int, PurchaseRequisitionItem> Berindeks ID, dengan relasi requisition
     */
    public function lockAll(iterable $itemIds): Collection
    {
        $ids = collect($itemIds)->unique()->values()->all();
        $parents = PurchaseRequisitionItem::query()->whereKey($ids)->distinct()->pluck('requisition_id');
        $requisitions = PurchaseRequisition::query()->whereKey($parents)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return PurchaseRequisitionItem::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()
            ->each(fn (PurchaseRequisitionItem $item) => $item->setRelation('requisition', $requisitions->get($item->requisition_id)))->keyBy('id');
    }

    /** @param iterable<PurchaseRequisitionItem> $items */
    public function execute(iterable $items, ?string $note = null): void
    {
        $this->transact($this->context->actor(), function () use ($items, $note): void {
            foreach (collect($items)->pluck('requisition_id')->unique()->sort() as $id) {
                $requisition = PurchaseRequisition::query()->lockForUpdate()->findOrFail($id);
                $target = $this->target($requisition);

                if ($target !== $requisition->status) {
                    // Kembali ke disetujui bukan persetujuan baru, sehingga peristiwanya dibedakan.
                    $this->transition($requisition, $target, 'requisition.'.($target === RequisitionStatus::Approved ? 'reopened' : $target->value), ['note' => $note]);
                }
            }
        });
    }

    /** PR hanya dapat diadakan setelah disetujui dan tidak sedang diusulkan berganti metode. */
    public function ensureProcurable(PurchaseRequisition $requisition): void
    {
        if (! in_array($requisition->status, [RequisitionStatus::Approved, RequisitionStatus::InSourcing, RequisitionStatus::PartiallyOrdered], true)) {
            throw new BusinessRuleException(__('PR :number berstatus :status, sehingga tidak dapat diadakan.', ['number' => $requisition->number, 'status' => $requisition->status->label()]));
        }

        if ($requisition->methodChanges()->whereNotNull('open_key')->lockForUpdate()->exists()) {
            throw new BusinessRuleException(__('PR :number masih menunggu keputusan penggantian metode.', ['number' => $requisition->number]));
        }
    }

    private function target(PurchaseRequisition $requisition): RequisitionStatus
    {
        // Dibaca dengan kunci agar perubahan yang baru di-commit proses lain ikut terhitung.
        $items = $requisition->items()->lockForUpdate()->get();
        $isOrdered = fn (PurchaseRequisitionItem $item): bool => Quantity::compare($item->ordered_quantity, '0') > 0;
        $hasDraftOrder = fn (): bool => PurchaseOrderAllocation::query()->active()->whereIn('pr_item_id', $items->modelKeys())->lockForUpdate()->exists();

        return match (true) {
            $items->every(fn (PurchaseRequisitionItem $item): bool => Quantity::compare($item->ordered_quantity, $item->quantity) >= 0) => RequisitionStatus::Ordered,
            $items->contains($isOrdered) => RequisitionStatus::PartiallyOrdered,
            $items->contains(fn (PurchaseRequisitionItem $item): bool => Quantity::compare($item->sourced_quantity, '0') > 0), $hasDraftOrder() => RequisitionStatus::InSourcing,
            default => RequisitionStatus::Approved,
        };
    }
}
