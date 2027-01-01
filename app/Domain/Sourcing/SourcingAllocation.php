<?php

namespace App\Domain\Sourcing;

use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use App\Domain\Requisition\Actions\SyncRequisitionProgress;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingItemSource;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Mengambil jumlah dari item PR ke paket dan mengembalikannya. Satu jumlah tidak pernah berada di dua paket.
 * Dipanggil di dalam transaksi Action pemanggil.
 */
class SourcingAllocation
{
    public function __construct(private readonly SyncRequisitionProgress $progress, private readonly Modules $modules) {}

    /** @return Builder<PurchaseRequisitionItem> Item PR yang masih dapat dimasukkan ke paket jenis ini */
    public function availableItems(SourcingType $type = SourcingType::Rfq): Builder
    {
        return PurchaseRequisitionItem::query()->whereRaw('sourced_quantity + closed_quantity < quantity')
            ->whereHas('requisition', fn (Builder $requisition) => $requisition
                ->whereIn('status', [RequisitionStatus::Approved, RequisitionStatus::InSourcing, RequisitionStatus::PartiallyOrdered])
                ->whereIn('method', $this->methods($type))
                ->whereDoesntHave('methodChanges', fn (Builder $changes) => $changes->whereNotNull('open_key')));
    }

    public function available(PurchaseRequisitionItem $item): string
    {
        return Quantity::subtract($item->neededQuantity(), $item->sourced_quantity);
    }

    /**
     * Mengisi paket dari sisa item PR. Item katalog yang sama dari beberapa PR digabung menjadi satu baris.
     *
     * @param  list<int>  $prItemIds
     */
    public function fill(SourcingPackage $package, array $prItemIds): void
    {
        $items = $this->progress->lockAll($prItemIds);

        if ($items->count() !== count(array_unique($prItemIds))) {
            throw new BusinessRuleException(__('Ada item PR yang tidak ditemukan.'));
        }

        $lines = [];

        foreach ($items as $item) {
            $this->ensureUsable($item, $package->type);
            $key = $item->item_id === null ? "pr:{$item->id}" : "item:{$item->item_id}:{$item->unit_id}:".hash('xxh128', trim((string) $item->specification));
            $lines[$key][] = $item;
        }

        foreach (array_values($lines) as $index => $group) {
            $line = $package->items()->make([
                ...$group[0]->only(['item_id', 'category_id', 'description', 'specification', 'unit_id']), 'sequence' => $index + 1,
                'quantity' => array_reduce($group, fn (string $sum, PurchaseRequisitionItem $item): string => Quantity::add($sum, $this->available($item)), '0'),
            ]);
            $line->save();

            foreach ($group as $item) {
                $line->sources()->save((new SourcingItemSource)->forceFill(['pr_item_id' => $item->id, 'quantity' => $this->available($item)]));
                $item->forceFill(['sourced_quantity' => $item->neededQuantity()])->save();
            }
        }

        $this->progress->execute($items, $package->number);
    }

    /** Mengosongkan paket draft sebelum diisi ulang. */
    public function clear(SourcingPackage $package): void
    {
        $this->release($package);
        $package->items()->get()->each(fn (SourcingItem $item) => $item->delete());
    }

    /**
     * Mengembalikan jumlah yang tidak akan dipesan lewat paket ini.
     *
     * @param  list<int>|null  $sourcingItemIds  Null berarti semua item
     */
    public function release(SourcingPackage $package, ?array $sourcingItemIds = null, ?string $note = null): void
    {
        $this->releaseSources(SourcingItemSource::query()->whereIn('sourcing_item_id', $package->items()->when($sourcingItemIds !== null, fn (Builder $query) => $query->whereKey($sourcingItemIds))->select('id'))->orderBy('pr_item_id')->get(), $note);
    }

    /** Mengembalikan jumlah yang sudah dimenangkan tetapi tidak jadi dipesan, dari semua paket PR ini yang sudah selesai. */
    public function releaseSettled(PurchaseRequisition $requisition, ?string $note = null): void
    {
        $this->releaseSources($this->sourcesOf($requisition)->get(), $note);
    }

    /** @return Collection<int, SourcingPackage> Paket yang masih berjalan dan memuat item PR ini */
    public function unsettledPackages(PurchaseRequisition $requisition): Collection
    {
        return SourcingPackage::query()->whereHas('items.sources', fn (Builder $sources) => $sources->whereIn('pr_item_id', $requisition->items()->select('id')))
            ->orderBy('id')->get()->filter(fn (SourcingPackage $package): bool => ! $package->status->isSettled($package->type))->values();
    }

    /** @return Builder<SourcingItemSource> */
    private function sourcesOf(PurchaseRequisition $requisition): Builder
    {
        return SourcingItemSource::query()->whereIn('pr_item_id', $requisition->items()->select('id'))->orderBy('pr_item_id')->orderBy('id');
    }

    /** @param Collection<int, SourcingItemSource> $sources */
    private function releaseSources(Collection $sources, ?string $note): void
    {
        $items = $this->progress->lockAll($sources->map(fn (SourcingItemSource $source): int => $source->pr_item_id));

        foreach ($sources as $source) {
            $remaining = $this->remaining($source);

            if (Quantity::compare($remaining, '0') <= 0) {
                continue;
            }

            $item = $items->get($source->pr_item_id) ?? throw new BusinessRuleException(__('Ada item PR yang tidak ditemukan.'));
            $source->forceFill(['released_quantity' => Quantity::add($source->released_quantity, $remaining)])->save();
            $item->forceFill(['sourced_quantity' => Quantity::subtract($item->sourced_quantity, $remaining)])->save();
        }

        $this->progress->execute($items, $note);
    }

    /** @param list<int> $awardIds Item paket yang tidak dimenangkan siapa pun kembali ke PR */
    public function releaseUnawarded(SourcingPackage $package, array $awardIds): void
    {
        $awarded = AwardItem::query()->whereIn('award_id', $awardIds)->pluck('sourcing_item_id')->all();
        $unawarded = array_values($package->items()->whereKeyNot($awarded)->pluck('id')->map(intval(...))->all());

        if ($unawarded !== []) {
            $this->release($package, $unawarded, $package->number);
        }
    }

    /** Jumlah yang belum dikembalikan ke PR dan belum masuk PO. */
    public function remaining(SourcingItemSource $source, ?int $exceptOrderId = null): string
    {
        $ordered = (string) PurchaseOrderAllocation::query()->active($exceptOrderId)->where('pr_item_id', $source->pr_item_id)
            ->join('award_items', 'award_items.id', '=', 'purchase_order_items.award_item_id')->where('award_items.sourcing_item_id', $source->sourcing_item_id)
            ->lockForUpdate()->sum('purchase_order_item_allocations.quantity');

        return Quantity::subtract(Quantity::subtract($source->quantity, $source->released_quantity), $ordered);
    }

    private function ensureUsable(PurchaseRequisitionItem $item, SourcingType $type): void
    {
        /** @var PurchaseRequisition $requisition */
        $requisition = $item->requisition;
        $this->progress->ensureProcurable($requisition);

        if (! in_array($requisition->method, $this->methods($type), true)) {
            throw new BusinessRuleException(__('PR :number memakai metode :method, bukan :type.', ['number' => $requisition->number, 'method' => $requisition->method?->label(), 'type' => $type->label()]));
        }

        if (Quantity::compare($this->available($item), '0') <= 0) {
            throw new BusinessRuleException(__('Item ":item" dari PR :number sudah masuk paket lain.', ['item' => $item->description, 'number' => $requisition->number]));
        }
    }

    /** @return list<ProcurementMethod> Tanpa modul E-Tendering, PR bernilai besar memakai RFQ (PRD 9.1). */
    private function methods(SourcingType $type): array
    {
        $isTendering = $this->modules->isEnabled(Module::Tendering);

        return match ($type) {
            SourcingType::Rfq => $isTendering ? [ProcurementMethod::Rfq] : [ProcurementMethod::Rfq, ProcurementMethod::Tender],
            SourcingType::Tender => $isTendering ? [ProcurementMethod::Tender] : [],
        };
    }
}
