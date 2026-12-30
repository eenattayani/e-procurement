<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Requisition\RequisitionReadiness;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\Settings;
use Illuminate\Support\Str;

/** Menyalin isi PR menjadi draft baru milik penyalin. Tanggal, lampiran, dan persetujuan tidak ikut. */
class CopyRequisition extends RequisitionAction
{
    public function __construct(
        private readonly SaveRequisition $save,
        private readonly RequisitionReadiness $readiness,
        private readonly Settings $settings,
    ) {}

    public function execute(User $actor, PurchaseRequisition $source): PurchaseRequisition
    {
        $this->authorize($actor, 'view', $source);
        $this->authorize($actor, 'create', PurchaseRequisition::class);

        return $this->transact($actor, function () use ($actor, $source): PurchaseRequisition {
            $items = $source->items()->with('planItem.plan')->get();
            $active = fn (string $model, string $key): array => $model::query()->whereKey($items->pluck($key)->filter())->where('is_active', true)->pluck('id')->all();

            $catalog = $active(Item::class, 'item_id');
            $categories = $active(Category::class, 'category_id');
            $units = $active(Unit::class, 'unit_id');
            // Anggaran divisi lain, tahun lalu, atau yang sudah ditutup dipilih ulang oleh penyalin.
            $budgets = Budget::query()->whereKey($items->pluck('budget_id')->filter())
                ->where(['division_id' => $actor->division_id, 'is_active' => true])
                ->where('fiscal_year', '>=', now($this->settings->timezone())->year)->pluck('id')->all();

            $unusable = $items->reject(fn (PurchaseRequisitionItem $item): bool => in_array($item->category_id, $categories, true) && in_array($item->unit_id, $units, true));

            if ($unusable->isNotEmpty()) {
                throw new BusinessRuleException(__('PR tidak dapat disalin karena kategori atau satuan item ini sudah nonaktif: :items.', ['items' => $unusable->pluck('description')->implode(', ')]));
            }

            $copy = $this->save->execute($actor, [
                'title' => Str::limit($source->title, 255, ''),
                'purpose' => $source->purpose,
                'priority' => $source->priority,
                'unplanned_reason' => $source->unplanned_reason,
                'tax_id' => $source->tax_id === null ? null : Tax::query()->validOn(now($this->settings->timezone())->toDateString())->where('code', $source->tax_code)->value('id'),
                'items' => $items->map(function (PurchaseRequisitionItem $item) use ($actor, $source, $catalog, $budgets): array {
                    $planItem = $source->division_id === $actor->division_id ? $this->readiness->currentPlanItem($item) : null;

                    return [
                        ...$item->only(['category_id', 'description', 'specification', 'unit_id', 'quantity', 'estimated_price']),
                        'item_id' => in_array($item->item_id, $catalog, true) ? $item->item_id : null,
                        'budget_id' => in_array($item->budget_id, $budgets, true) ? $item->budget_id : null,
                        'plan_item_id' => $planItem !== null && $planItem->category_id === $item->category_id && in_array($planItem->budget_id, $budgets, true) ? $planItem->id : null,
                    ];
                })->all(),
            ], copiedFrom: $source);

            Audit::record('requisition.copied', $copy, properties: ['note' => __('Disalin dari :number', ['number' => (string) $source->number])]);

            return $copy;
        });
    }
}
