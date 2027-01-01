<?php

namespace App\Domain\Requisition\Models;

use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Unit;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Support\Audit\Auditable;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $requisition_id
 * @property int $sequence
 * @property int|null $plan_item_id
 * @property int|null $budget_id
 * @property int|null $item_id
 * @property int $category_id
 * @property string $description
 * @property string|null $specification
 * @property int $unit_id
 * @property string $quantity
 * @property string $estimated_price
 * @property string $estimated_subtotal
 * @property string $estimated_tax
 * @property string $estimated_total
 * @property string $sourced_quantity
 * @property string $ordered_quantity
 * @property string $closed_quantity Tidak jadi dipesan
 * @property string $closed_amount Cadangan anggaran yang dilepas bersamanya
 */
class PurchaseRequisitionItem extends Model
{
    use Auditable;

    protected $fillable = ['sequence', 'plan_item_id', 'budget_id', 'item_id', 'category_id', 'description', 'specification', 'unit_id', 'quantity', 'estimated_price'];

    protected $attributes = ['plan_item_id' => null, 'budget_id' => null, 'item_id' => null, 'specification' => null, 'sourced_quantity' => '0', 'ordered_quantity' => '0', 'closed_quantity' => '0', 'closed_amount' => '0'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer', 'quantity' => 'decimal:4', 'estimated_price' => 'decimal:2', 'estimated_subtotal' => 'decimal:2',
            'estimated_tax' => 'decimal:2', 'estimated_total' => 'decimal:2', 'sourced_quantity' => 'decimal:4', 'ordered_quantity' => 'decimal:4', 'closed_quantity' => 'decimal:4', 'closed_amount' => 'decimal:2',
        ];
    }

    /** Jumlah yang masih dibutuhkan, di luar sisa yang ditutup. */
    public function neededQuantity(): string
    {
        return Quantity::subtract($this->quantity, $this->closed_quantity);
    }

    /** Jumlah yang belum ada di PO yang disetujui. */
    public function openQuantity(): string
    {
        return Quantity::subtract($this->neededQuantity(), $this->ordered_quantity);
    }

    public function remainingEstimate(): Money
    {
        return Money::of($this->estimated_total)->subtract(Money::of($this->closed_amount));
    }

    /** @return BelongsTo<PurchaseRequisition, $this> */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'requisition_id');
    }

    /** @return BelongsTo<ProcurementPlanItem, $this> */
    public function planItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementPlanItem::class, 'plan_item_id');
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    protected function auditedAttributes(): array
    {
        return ['requisition_id', ...$this->fillable];
    }
}
