<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bagian item PR yang dipakai paket. Ditulis hanya oleh SourcingAllocation.
 *
 * @property int $id
 * @property int $sourcing_item_id
 * @property int $pr_item_id
 * @property string $quantity
 * @property string $released_quantity
 */
class SourcingItemSource extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['released_quantity' => '0'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'released_quantity' => 'decimal:4'];
    }

    /** @return BelongsTo<SourcingItem, $this> */
    public function sourcingItem(): BelongsTo
    {
        return $this->belongsTo(SourcingItem::class);
    }

    /** @return BelongsTo<PurchaseRequisitionItem, $this> */
    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisitionItem::class, 'pr_item_id');
    }
}
