<?php

namespace App\Domain\Requisition;

use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldType;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Settings\Settings;
use Illuminate\Support\Collection;

/** Kelengkapan PR sebelum diajukan. Kecukupan anggaran diperiksa terpisah karena membutuhkan kunci baris. */
class RequisitionReadiness
{
    public function __construct(private readonly Modules $modules, private readonly Settings $settings) {}

    /** @return list<string> Yang harus diperbaiki sebelum PR dapat diajukan */
    public function problems(PurchaseRequisition $requisition): array
    {
        $items = $requisition->items()->with(['budget', 'planItem.plan'])->get();
        $today = now($this->settings->timezone())->toDateString();

        $problems = array_filter([
            $items->isEmpty() ? __('Tambahkan minimal satu item.') : null,
            $requisition->needed_at === null ? __('Isi tanggal dibutuhkan.') : null,
            $requisition->needed_at !== null && $requisition->needed_at->toDateString() < $today ? __('Tanggal dibutuhkan sudah lewat.') : null,
            $this->needsUnplannedReason($items) && blank($requisition->unplanned_reason) ? __('Isi alasan karena ada item di luar rencana.') : null,
            ...$items->map(fn (PurchaseRequisitionItem $item): ?string => $this->budgetProblem($requisition, $item))->all(),
            ...$items->map(fn (PurchaseRequisitionItem $item): ?string => $this->planProblem($item))->all(),
            ...$this->customFieldProblems($requisition),
        ]);

        return array_values(array_unique($problems));
    }

    /** @param Collection<int, PurchaseRequisitionItem> $items */
    private function needsUnplannedReason(Collection $items): bool
    {
        return $this->modules->isEnabled(Module::Planning) && $items->contains(fn (PurchaseRequisitionItem $item): bool => $item->plan_item_id === null);
    }

    private function budgetProblem(PurchaseRequisition $requisition, PurchaseRequisitionItem $item): ?string
    {
        $budget = $item->budget;
        $name = ['item' => $item->description];

        return match (true) {
            $budget === null => __('Pilih anggaran untuk ":item".', $name),
            ! $budget->is_active => __('Anggaran untuk ":item" sudah ditutup.', $name),
            // Tahun anggaran mengikuti tanggal dibutuhkan (K-51).
            $requisition->needed_at !== null && $budget->fiscal_year !== $requisition->needed_at->year => __('Anggaran untuk ":item" harus dari tahun :year, sesuai tanggal dibutuhkan.', [...$name, 'year' => $requisition->needed_at->year]),
            default => null,
        };
    }

    private function planProblem(PurchaseRequisitionItem $item): ?string
    {
        if ($item->plan_item_id === null || ! $this->modules->isEnabled(Module::Planning)) {
            return null;
        }

        $current = $this->currentPlanItem($item);

        return match (true) {
            $current === null => __('Item rencana untuk ":item" sudah tidak berlaku. Pilih ulang.', ['item' => $item->description]),
            $current->budget_id === null => __('Item rencana untuk ":item" belum dialokasikan Finance.', ['item' => $item->description]),
            $current->budget_id !== $item->budget_id => __('Anggaran untuk ":item" berbeda dengan anggaran di rencana.', ['item' => $item->description]),
            default => null,
        };
    }

    /** Draft yang merujuk revisi lama mengikuti item yang sama di rencana yang sedang berlaku. */
    public function currentPlanItem(PurchaseRequisitionItem $item): ?ProcurementPlanItem
    {
        $planItem = $item->planItem;

        return match (true) {
            $planItem === null => null,
            $planItem->plan?->status === PlanStatus::Active => $planItem,
            default => ProcurementPlanItem::query()->where('lineage', $planItem->lineage)->whereRelation('plan', 'status', PlanStatus::Active)->first(),
        };
    }

    /** @return list<string> */
    private function customFieldProblems(PurchaseRequisition $requisition): array
    {
        $values = $requisition->customFields();

        return CustomFieldDefinition::query()->activeFor($requisition::customFieldEntity())->where('is_required', true)->get()
            ->filter(fn (CustomFieldDefinition $field): bool => $field->type === CustomFieldType::Checkbox ? ($values[$field->key] ?? null) !== true : blank($values[$field->key] ?? null))
            ->map(fn (CustomFieldDefinition $field): string => __('Isi :field.', ['field' => $field->label]))
            ->values()->all();
    }
}
