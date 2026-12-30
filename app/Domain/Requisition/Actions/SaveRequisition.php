<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Requisition\Enums\RequisitionPriority;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Requisition\RequisitionTotals;
use App\Support\Audit\Audit;
use App\Support\CustomFields\SaveCustomFieldValues;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Membuat PR untuk divisi pembuatnya, atau mengubahnya selama draft atau diminta revisi. */
class SaveRequisition extends RequisitionAction
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly SaveCustomFieldValues $saveCustomFields,
        private readonly RequisitionTotals $totals,
        private readonly Modules $modules,
        private readonly Settings $settings,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?PurchaseRequisition $requisition = null, ?PurchaseRequisition $copiedFrom = null): PurchaseRequisition
    {
        $this->authorize($actor, $requisition ? 'update' : 'create', $requisition ?? PurchaseRequisition::class);
        $validated = $this->validate($data);

        return $this->transact($actor, function () use ($actor, $data, $validated, $requisition, $copiedFrom): PurchaseRequisition {
            $isNew = $requisition === null;

            if ($isNew) {
                $requisition = (new PurchaseRequisition)->forceFill([
                    'division_id' => $actor->division_id ?? throw new BusinessRuleException(__('Akun Anda belum memiliki divisi. Hubungi administrator.')),
                    'requester_id' => $actor->id, 'status' => RequisitionStatus::Draft, 'copied_from_id' => $copiedFrom?->id,
                ]);
            } else {
                $requisition = $this->lockEditable($requisition);

                if (isset($data['lock_version']) && (int) $data['lock_version'] !== $requisition->lock_version) {
                    throw new BusinessRuleException(__('PR ini sudah diubah di jendela lain. Muat ulang halaman sebelum menyimpan.'));
                }
            }

            $requisition->fill(collect($validated)->only($requisition->getFillable())->all());
            $this->copyTax($requisition, isset($validated['tax_id']) ? (int) $validated['tax_id'] : null);

            /** @var list<array<string, mixed>> $lines */
            $lines = array_values($validated['items'] ?? []);
            $this->checkReferences($requisition, $lines);

            $existing = $isNew ? new Collection : $requisition->items()->lockForUpdate()->get()->keyBy('id');
            $items = collect($lines)->map(function (array $line, int $index) use ($existing): PurchaseRequisitionItem {
                $item = isset($line['id']) ? $existing->pull((int) $line['id']) : null;
                $item ??= new PurchaseRequisitionItem;

                return $item->fill([...collect($line)->except('id')->all(), 'sequence' => $index + 1]);
            });

            $this->totals->apply($requisition, $items);
            $requisition->forceFill([
                'is_unplanned' => $this->modules->isEnabled(Module::Planning) && $items->contains(fn (PurchaseRequisitionItem $item): bool => $item->plan_item_id === null),
                'lock_version' => $requisition->lock_version + 1,
            ])->save();

            $existing->each(fn (PurchaseRequisitionItem $removed) => $removed->delete());
            $requisition->items()->saveMany($items);

            if (is_array($data['custom_fields'] ?? null)) {
                $this->saveCustomFields->execute($actor, $requisition, $data['custom_fields']);
            }

            if ($isNew) {
                Audit::record('requisition.created', $requisition);
                $requisition->forceFill(['number' => $this->numbers->next(DocumentType::PurchaseRequisition)])->save();
            }

            return $requisition->unsetRelations();
        });
    }

    /**
     * Draft boleh belum lengkap. Kelengkapannya diperiksa SubmitRequisition.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        if (($data['priority'] ?? null) instanceof RequisitionPriority) {
            $data['priority'] = $data['priority']->value;
        }

        return Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'purpose' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(RequisitionPriority::class)],
            'needed_at' => ['nullable', 'date_format:Y-m-d'],
            'unplanned_reason' => ['nullable', 'string', 'max:2000'],
            'tax_id' => ['nullable', 'integer'],
            'items' => ['nullable', 'array', 'max:200'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.plan_item_id' => ['nullable', 'integer'],
            'items.*.budget_id' => ['nullable', 'integer'],
            'items.*.item_id' => ['nullable', 'integer'],
            'items.*.category_id' => ['required', 'integer'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.specification' => ['nullable', 'string', 'max:5000'],
            'items.*.unit_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:99999999999'],
            'items.*.estimated_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999999999'],
        ], attributes: [
            'title' => __('Judul'), 'purpose' => __('Tujuan'), 'priority' => __('Prioritas'), 'needed_at' => __('Tanggal dibutuhkan'),
            'unplanned_reason' => __('Alasan di luar rencana'), 'tax_id' => __('Pajak'), 'items' => __('Item'), 'items.*.category_id' => __('Kategori'),
            'items.*.description' => __('Uraian'), 'items.*.specification' => __('Spesifikasi'), 'items.*.unit_id' => __('Satuan'),
            'items.*.quantity' => __('Jumlah'), 'items.*.estimated_price' => __('Harga satuan'),
        ])->validate();
    }

    private function copyTax(PurchaseRequisition $requisition, ?int $taxId): void
    {
        $tax = null;

        if ($taxId !== null) {
            $tax = Tax::query()->where('kind', TaxKind::Addition)->validOn(now($this->settings->timezone())->toDateString())->find($taxId)
                ?? throw ValidationException::withMessages(['tax_id' => __('Pajak ini tidak berlaku hari ini.')]);
        }

        $requisition->forceFill([
            'tax_id' => $tax?->id, 'tax_code' => $tax?->code, 'tax_rate' => $tax?->rate,
            'tax_base_numerator' => $tax?->base_numerator, 'tax_base_denominator' => $tax?->base_denominator,
        ]);
    }

    /**
     * Rujukan diperiksa sekaligus agar PR dengan banyak item tidak memicu satu query per baris.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function checkReferences(PurchaseRequisition $requisition, array $lines): void
    {
        $ids = fn (string $key): array => array_values(array_unique(array_filter(array_map(intval(...), array_column($lines, $key)))));

        $categories = Category::query()->whereKey($ids('category_id'))->where('is_active', true)->get()->keyBy('id');
        $units = Unit::query()->whereKey($ids('unit_id'))->where('is_active', true)->get()->keyBy('id');
        $catalog = Item::query()->whereKey($ids('item_id'))->where('is_active', true)->get()->keyBy('id');
        // Anggaran dan rencana divisi lain diperlakukan sama seperti yang tidak ada.
        $budgets = Budget::query()->whereKey($ids('budget_id'))->where('division_id', $requisition->division_id)->get()->keyBy('id');
        $planItems = ProcurementPlanItem::query()->whereKey($ids('plan_item_id'))
            ->whereHas('plan', fn (Builder $plan) => $plan->where('division_id', $requisition->division_id))->get()->keyBy('id');
        $errors = [];

        foreach ($lines as $index => $line) {
            $category = (int) $line['category_id'];
            $unit = $units->get((int) $line['unit_id']);
            $item = isset($line['item_id']) ? $catalog->get((int) $line['item_id']) : null;
            $budget = isset($line['budget_id']) ? $budgets->get((int) $line['budget_id']) : null;
            $planItem = isset($line['plan_item_id']) ? $planItems->get((int) $line['plan_item_id']) : null;

            $errors += array_filter([
                "items.{$index}.category_id" => $categories->has($category) ? null : __('Kategori tidak ditemukan atau nonaktif.'),
                "items.{$index}.unit_id" => $unit !== null ? null : __('Satuan tidak ditemukan atau nonaktif.'),
                "items.{$index}.item_id" => match (true) {
                    ! isset($line['item_id']) => null,
                    $item === null => __('Barang/jasa tidak ditemukan atau nonaktif.'),
                    $item->category_id !== $category => __('Kategori tidak sesuai dengan barang/jasa.'),
                    default => null,
                },
                "items.{$index}.quantity" => $unit !== null && ! $this->fitsUnit((string) $line['quantity'], $unit)
                    ? __('Satuan :unit menerima paling banyak :places angka desimal.', ['unit' => $unit->name, 'places' => $unit->decimal_places]) : null,
                "items.{$index}.plan_item_id" => match (true) {
                    ! isset($line['plan_item_id']) => null,
                    $planItem === null => __('Item rencana tidak ditemukan di divisi Anda.'),
                    $planItem->category_id !== $category => __('Kategori tidak sesuai dengan item rencana.'),
                    default => null,
                },
                "items.{$index}.budget_id" => match (true) {
                    ! isset($line['budget_id']) => null,
                    $budget === null => __('Anggaran tidak ditemukan di divisi Anda.'),
                    ! $budget->covers($category) => __('Anggaran ini tidak untuk kategori yang dipilih.'),
                    default => null,
                },
            ]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function fitsUnit(string $quantity, Unit $unit): bool
    {
        $decimals = rtrim(explode('.', $quantity)[1] ?? '', '0');

        return strlen($decimals) <= $unit->decimal_places;
    }
}
