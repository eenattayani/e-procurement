<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Contract\ContractCeiling;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Ordering\OrderQuantities;
use App\Domain\Ordering\OrderTotals;
use App\Domain\Requisition\Actions\SyncRequisitionProgress;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingItemSource;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Audit\Audit;
use App\Support\CustomFields\SaveCustomFieldValues;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Membuat draft PO dari pemenang yang disetujui atau dari PR pembelian langsung, dan mengubahnya selama draft.
 * Harga PO dari pemenang selalu mengikuti harga yang disetujui.
 *
 * @phpstan-type OrderLine array{item: PurchaseOrderItem, sources: array<int, string>}
 */
class SavePurchaseOrder extends OrderAction
{
    public function __construct(
        private readonly OrderQuantities $quantities,
        private readonly OrderTotals $totals,
        private readonly SyncRequisitionProgress $progress,
        private readonly VendorEligibility $eligibility,
        private readonly ContractCeiling $contracts,
        private readonly Modules $modules,
        private readonly SaveCustomFieldValues $saveCustomFields,
        private readonly DocumentNumberGenerator $numbers,
        private readonly Settings $settings,
        private readonly DocumentContributors $contributors,
    ) {}

    /** @param array<string, mixed> $data `lines` merujuk ID item pemenang atau ID item PR sesuai sumbernya */
    public function execute(User $actor, array $data, PurchaseOrder|Award|PurchaseRequisition $target): PurchaseOrder
    {
        $isNew = ! $target instanceof PurchaseOrder;
        $this->authorize($actor, $isNew ? 'create' : 'update', $isNew ? PurchaseOrder::class : $target);
        $validated = $this->validate($data);

        return $this->transact($actor, function () use ($actor, $data, $validated, $target, $isNew): PurchaseOrder {
            $this->contracts->lock(isset($validated['contract_id']) ? (int) $validated['contract_id'] : ($target instanceof PurchaseOrder ? $target->contract_id : null));
            $order = $target instanceof PurchaseOrder ? $this->lock($target, OrderStatus::Draft) : $this->start($actor, $target, $validated);

            if (! $isNew && isset($data['lock_version']) && (int) $data['lock_version'] !== $order->lock_version) {
                throw new BusinessRuleException(__('PO ini sudah diubah di jendela lain. Muat ulang halaman sebelum menyimpan.'));
            }

            if ($order->source === OrderSource::Direct && $order->version === 1 && isset($validated['vendor_id'])) {
                $order->forceFill(['vendor_id' => $this->vendor((int) $validated['vendor_id'])->id]);
            }

            // Tanpa modul Kontrak, isian ini tidak tampil dan rujukan lama dibiarkan.
            if (array_key_exists('contract_id', $validated) && $this->modules->isEnabled(Module::Contract)) {
                $order->forceFill(['contract_id' => $validated['contract_id'] === null ? null : (int) $validated['contract_id']]);
            }

            $rows = [];

            foreach ($validated['lines'] as $row) {
                if (Quantity::compare((string) $row['quantity'], '0') > 0) {
                    $rows[(int) $row['id']] = $row;
                }
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['lines' => __('Isi jumlah untuk minimal satu item.')]);
            }

            $previous = $isNew ? [] : $order->allocations()->pluck('pr_item_id')->all();
            $existing = $isNew ? new Collection : $order->items()->with('allocations')->get()->toBase();
            $lines = $order->source === OrderSource::Award ? $this->awardLines($order, $rows, $existing, $previous) : $this->directLines($order, $rows, $existing, $previous);
            $items = $lines->pluck('item')->values()->each(fn (PurchaseOrderItem $item, int $index) => $item->fill(['sequence' => $index + 1]));

            $tax = $this->tax($validated['tax_id'] ?? null, TaxKind::Addition, 'tax_id');
            $withholding = $this->tax($validated['withholding_tax_id'] ?? null, TaxKind::Withholding, 'withholding_tax_id');
            $this->totals->apply($order, $items, $tax);
            $this->contracts->ensureAllowed($order);
            $order->fill([...collect($validated)->only($order->getFillable())->all(), 'payment_term_id' => $this->paymentTerm($validated['payment_term_id'] ?? null)])
                ->forceFill(['lock_version' => $order->lock_version + 1])->save();

            if ($isNew) {
                $order->forceFill(['number' => $this->numbers->next(DocumentType::PurchaseOrder)])->save();
                Audit::record('order.created', $order);
            }

            $this->contributors->record($actor, $order);
            $existing->whereNotIn('id', $items->pluck('id')->filter()->all())->each(fn (PurchaseOrderItem $removed) => $removed->delete());
            $lines->each(fn (array $line) => $this->storeLine($order, $line));
            $this->storeTaxes($order, array_values(array_filter([$tax, $withholding])));

            if (is_array($data['custom_fields'] ?? null)) {
                $this->saveCustomFields->execute($actor, $order, $data['custom_fields']);
            }

            $touched = [...$previous, ...$lines->flatMap(fn (array $line): array => array_keys($line['sources']))->all()];
            $this->progress->execute(PurchaseRequisitionItem::query()->whereKey($touched)->get(), $order->number);

            return $order->unsetRelations();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        return Validator::make($data, [
            'vendor_id' => ['nullable', 'integer'],
            'contract_id' => ['nullable', 'integer', 'exists:contracts,id'],
            'payment_term_id' => ['nullable', 'integer'],
            'delivery_at' => ['nullable', 'date_format:Y-m-d'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:5000'],
            'tax_id' => ['nullable', 'integer'],
            'withholding_tax_id' => ['nullable', 'integer'],
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999999999'],
            'lines.*.discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999999999'],
        ], attributes: [
            'vendor_id' => __('Vendor'), 'contract_id' => __('Kontrak'), 'payment_term_id' => __('Syarat bayar'), 'delivery_at' => __('Jadwal kirim'), 'delivery_address' => __('Alamat pengiriman'), 'note' => __('Catatan'),
            'tax_id' => __('Pajak'), 'withholding_tax_id' => __('PPh'), 'lines' => __('Item'), 'lines.*.quantity' => __('Jumlah'), 'lines.*.unit_price' => __('Harga satuan'), 'lines.*.discount' => __('Diskon'),
        ])->validate();
    }

    /** @param array<string, mixed> $validated */
    private function start(User $actor, Award|PurchaseRequisition $source, array $validated): PurchaseOrder
    {
        $order = (new PurchaseOrder)->forceFill(['status' => OrderStatus::Draft, 'created_by' => $actor->id, 'verification_token' => Str::random(40)]);

        if ($source instanceof Award) {
            $award = Award::query()->with('package')->lockForUpdate()->findOrFail($source->id);

            // PO tidak pernah mendahului persetujuan pemenang (M07).
            if ($award->status !== AwardStatus::Approved || $award->package?->status !== $award->package?->type->orderableStatus()) {
                throw new BusinessRuleException($award->package?->isTender() === true ? __('PO baru dapat dibuat setelah tender selesai.') : __('PO baru dapat dibuat setelah pemenang disetujui.'));
            }

            return $order->forceFill(['source' => OrderSource::Award, 'award_id' => $award->id, 'vendor_id' => $this->vendor($award->vendor_id)->id]);
        }

        if (! isset($validated['vendor_id'])) {
            throw ValidationException::withMessages(['vendor_id' => __('Pilih vendor.')]);
        }

        return $order->forceFill(['source' => OrderSource::Direct, 'requisition_id' => $source->id, 'vendor_id' => $this->vendor((int) $validated['vendor_id'])->id]);
    }

    private function vendor(int $id): Vendor
    {
        $vendor = Vendor::query()->find($id) ?? throw ValidationException::withMessages(['vendor_id' => __('Vendor tidak ditemukan.')]);
        $this->eligibility->ensureEligible($vendor);

        return $vendor;
    }

    /**
     * @param  array<int, array{quantity: string, unit_price?: string|null, discount?: string|null}>  $rows
     * @param  Collection<int, PurchaseOrderItem>  $existing
     * @param  array<int, int>  $previous
     * @return Collection<int, OrderLine>
     */
    private function awardLines(PurchaseOrder $order, array $rows, Collection $existing, array $previous): Collection
    {
        $awardItems = AwardItem::query()->with('item.unit')->where('award_id', $order->award_id)->whereKey(array_keys($rows))->get()->keyBy('id');
        $this->ensureFound($rows, $awardItems);
        $this->progress->lockAll([...$previous, ...SourcingItemSource::query()->whereIn('sourcing_item_id', $awardItems->pluck('sourcing_item_id'))->pluck('pr_item_id')->all()]);

        return collect($rows)->map(function (array $row, int $id) use ($order, $awardItems, $existing): array {
            /** @var AwardItem $awardItem */
            $awardItem = $awardItems->get($id);
            /** @var SourcingItem $sourced */
            $sourced = $awardItem->item;
            $available = $this->quantities->awarded($awardItem, $order->id);
            $remaining = array_reduce($available, Quantity::add(...), '0');
            $quantity = $this->quantity($id, (string) $row['quantity'], $remaining, $sourced->description, $sourced->unit->decimal_places ?? 4);

            $item = $existing->firstWhere('award_item_id', $id) ?? new PurchaseOrderItem;
            $item->fill([
                ...$sourced->only(['item_id', 'description', 'specification', 'unit_id']), 'award_item_id' => $id, 'quantity' => $quantity, 'unit_price' => $awardItem->unit_price,
                'discount' => $this->awardDiscount($awardItem, $quantity, $remaining, $order->id)->amount,
            ]);

            return ['item' => $item, 'sources' => $this->spread($quantity, $available)];
        })->values();
    }

    /** Diskon dibagi sebanding jumlah. Pesanan yang menghabiskan item mengambil sisanya, sehingga jumlah semua PO sama dengan nilai pemenang. */
    private function awardDiscount(AwardItem $awardItem, string $quantity, string $remaining, ?int $exceptOrderId): Money
    {
        $discount = Money::of($awardItem->discount);
        $others = PurchaseOrderItem::query()->where('award_item_id', $awardItem->id)
            ->when($exceptOrderId, fn ($query) => $query->where('purchase_order_id', '!=', $exceptOrderId))
            ->whereHas('purchaseOrder', fn ($query) => $query->where('status', '!=', OrderStatus::Cancelled))->get();
        $ordered = $others->reduce(fn (string $sum, PurchaseOrderItem $item): string => Quantity::add($sum, $item->quantity), $quantity);

        if (Quantity::compare($quantity, $remaining) === 0 && Quantity::compare($ordered, $awardItem->quantity) === 0) {
            return $others->reduce(fn (Money $left, PurchaseOrderItem $item): Money => $left->subtract(Money::of($item->discount)), $discount);
        }

        return $discount->portion($quantity, $awardItem->quantity);
    }

    /**
     * @param  array<int, array{quantity: string, unit_price?: string|null, discount?: string|null}>  $rows
     * @param  Collection<int, PurchaseOrderItem>  $existing
     * @param  array<int, int>  $previous
     * @return Collection<int, covariant OrderLine>
     */
    private function directLines(PurchaseOrder $order, array $rows, Collection $existing, array $previous): Collection
    {
        /** @var EloquentCollection<int, PurchaseRequisitionItem> $items */
        $items = $this->progress->lockAll([...$previous, ...array_keys($rows)])->where('requisition_id', $order->requisition_id);
        $this->ensureFound($rows, $items);
        $items->load('unit');
        $errors = [];

        /** @var PurchaseRequisition $requisition */
        $requisition = $items->firstOrFail()->requisition;
        $this->progress->ensureProcurable($requisition);

        if ($requisition->method !== ProcurementMethod::Direct) {
            throw new BusinessRuleException(__('PR :number memakai metode :method. PO dibuat dari hasil pemenang.', ['number' => $requisition->number, 'method' => $requisition->method?->label()]));
        }

        $lines = collect($rows)->map(function (array $row, int $id) use ($order, $items, $existing, &$errors): array {
            /** @var PurchaseRequisitionItem $source */
            $source = $items->get($id);
            $quantity = $this->quantity($id, (string) $row['quantity'], $this->quantities->direct($source, $order->id), $source->description, $source->unit->decimal_places ?? 4);

            if (blank($row['unit_price'] ?? null)) {
                $errors["lines.{$id}.unit_price"] = __('Isi harga satuan ":item".', ['item' => $source->description]);
            }

            $price = Money::of((string) (($row['unit_price'] ?? null) ?: '0'));
            $discount = Money::of((string) (($row['discount'] ?? null) ?: '0'));

            if ($price->multiply($quantity)->compare($discount) <= 0) {
                $errors["lines.{$id}.discount"] ??= __('Diskon ":item" harus lebih kecil dari jumlah harga.', ['item' => $source->description]);
            }

            $item = $existing->first(fn (PurchaseOrderItem $line): bool => $line->allocations->contains('pr_item_id', $id)) ?? new PurchaseOrderItem;
            $item->fill([...$source->only(['item_id', 'description', 'specification', 'unit_id']), 'quantity' => $quantity, 'unit_price' => $price->amount, 'discount' => $discount->amount]);

            return ['item' => $item, 'sources' => [$id => $quantity]];
        })->values();

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @param  Collection<int, covariant AwardItem|PurchaseRequisitionItem>  $found
     */
    private function ensureFound(array $rows, Collection $found): void
    {
        if ($found->only(array_keys($rows))->count() !== count($rows)) {
            throw new BusinessRuleException(__('Ada item yang bukan bagian dari sumber PO ini.'));
        }
    }

    private function quantity(int $id, string $quantity, string $remaining, string $description, int $decimals): string
    {
        if (Quantity::compare($quantity, $remaining) > 0) {
            throw ValidationException::withMessages(["lines.{$id}.quantity" => __('Jumlah ":item" melebihi sisa :remaining.', ['item' => $description, 'remaining' => Quantity::format($remaining)])]);
        }

        if (strlen(rtrim(explode('.', $quantity)[1] ?? '', '0')) > $decimals) {
            throw ValidationException::withMessages(["lines.{$id}.quantity" => __('Jumlah ":item" menerima paling banyak :places angka desimal.', ['item' => $description, 'places' => $decimals])]);
        }

        return Quantity::add($quantity, '0');
    }

    /**
     * Memenuhi item PR yang lebih dulu masuk paket.
     *
     * @param  array<int, string>  $available
     * @return array<int, string>
     */
    private function spread(string $quantity, array $available): array
    {
        $sources = [];

        foreach ($available as $prItemId => $remaining) {
            $taken = Quantity::min($quantity, $remaining);

            if (Quantity::compare($taken, '0') > 0) {
                $sources[$prItemId] = $taken;
                $quantity = Quantity::subtract($quantity, $taken);
            }
        }

        return $sources;
    }

    /** @param OrderLine $line */
    private function storeLine(PurchaseOrder $order, array $line): void
    {
        $item = $line['item'];
        $order->items()->save($item);
        $item->allocations()->delete();
        $budgets = PurchaseRequisitionItem::query()->whereKey(array_keys($line['sources']))->pluck('budget_id', 'id');
        $total = $left = Money::of($item->line_total)->add(Money::of($item->tax_amount));
        $last = array_key_last($line['sources']);

        foreach ($line['sources'] as $prItemId => $quantity) {
            $amount = $prItemId === $last ? $left : $total->portion($quantity, $item->quantity);
            $left = $left->subtract($amount);
            $item->allocations()->save((new PurchaseOrderAllocation)->forceFill(['pr_item_id' => $prItemId, 'budget_id' => $budgets[$prItemId], 'quantity' => $quantity, 'amount' => $amount->amount]));
        }
    }

    private function tax(mixed $id, TaxKind $kind, string $field): ?Tax
    {
        if ($id === null) {
            return null;
        }

        return Tax::query()->where('kind', $kind)->validOn(now($this->settings->timezone())->toDateString())->find((int) $id)
            ?? throw ValidationException::withMessages([$field => __('Pajak ini tidak berlaku hari ini.')]);
    }

    private function paymentTerm(mixed $id): ?int
    {
        if ($id === null) {
            return null;
        }

        return PaymentTerm::query()->where('is_active', true)->find((int) $id)->id
            ?? throw ValidationException::withMessages(['payment_term_id' => __('Syarat bayar tidak ditemukan atau nonaktif.')]);
    }

    /** @param list<Tax> $taxes */
    private function storeTaxes(PurchaseOrder $order, array $taxes): void
    {
        $order->taxes()->delete();

        foreach ($taxes as $tax) {
            $order->taxes()->save((new DocumentTax)->forceFill([
                'tax_id' => $tax->id, ...$tax->only(['code', 'name', 'kind', 'rate', 'base_numerator', 'base_denominator']),
                'base_amount' => $order->tax_base, 'tax_amount' => $tax->amountFor(Money::of($order->tax_base))->amount,
            ]));
        }
    }
}
