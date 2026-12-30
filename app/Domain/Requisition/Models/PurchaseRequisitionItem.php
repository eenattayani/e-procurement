<?php

namespace App\Domain\Requisition\Models;

use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Unit;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Support\Audit\Auditable;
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
 */
class PurchaseRequisitionItem extends Model
{
    use Auditable;

    protected $fillable = ['sequence', 'plan_item_id', 'budget_id', 'item_id', 'category_id', 'description', 'specification', 'unit_id', 'quantity', 'estimated_price'];

    protected $attributes = ['plan_item_id' => null, 'budget_id' => null, 'item_id' => null, 'specification' => null, 'sourced_quantity' => '0', 'ordered_quantity' => '0'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer', 'quantity' => 'decimal:4', 'estimated_price' => 'decimal:2', 'estimated_subtotal' => 'decimal:2',
            'estimated_tax' => 'decimal:2', 'estimated_total' => 'decimal:2', 'sourced_quantity' => 'decimal:4', 'ordered_quantity' => 'decimal:4',
        ];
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
