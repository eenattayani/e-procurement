<?php

namespace App\Domain\Ordering\Models;

use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Master\Models\Unit;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $sequence
 * @property int|null $award_item_id
 * @property int|null $item_id
 * @property string $description
 * @property string|null $specification
 * @property int $unit_id
 * @property string $quantity
 * @property string $unit_price
 * @property string $discount
 * @property string $line_total Setelah diskon, sebelum pajak
 * @property string $tax_amount
 * @property string $received_quantity
 * @property string $invoiced_quantity
 */
class PurchaseOrderItem extends Model
{
    use Auditable;

    protected $fillable = ['sequence', 'award_item_id', 'item_id', 'description', 'specification', 'unit_id', 'quantity', 'unit_price', 'discount'];

    protected $attributes = ['award_item_id' => null, 'item_id' => null, 'specification' => null, 'discount' => '0', 'tax_amount' => '0', 'received_quantity' => '0', 'invoiced_quantity' => '0'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer', 'quantity' => 'decimal:4', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'line_total' => 'decimal:2',
            'tax_amount' => 'decimal:2', 'received_quantity' => 'decimal:4', 'invoiced_quantity' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<AwardItem, $this> */
    public function awardItem(): BelongsTo
    {
        return $this->belongsTo(AwardItem::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<PurchaseOrderAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PurchaseOrderAllocation::class, 'po_item_id')->orderBy('id');
    }

    protected function auditedAttributes(): array
    {
        return ['purchase_order_id', 'description', 'quantity', 'unit_price', 'discount'];
    }
}
