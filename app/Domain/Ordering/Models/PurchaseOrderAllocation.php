<?php

namespace App\Domain\Ordering\Models;

use App\Domain\Budget\Models\Budget;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bagian baris PO yang memenuhi satu item PR dan membebani anggarannya.
 *
 * @property int $id
 * @property int $po_item_id
 * @property int $pr_item_id
 * @property int $budget_id
 * @property string $quantity
 * @property string $amount Termasuk pajak penambah (K-05)
 * @property string $committed_amount Nol sampai PO disetujui
 * @property string $released_reserve_amount
 * @property string $invoiced_quantity
 * @property string $realized_amount Nilai invoice yang sudah disetujui, termasuk pajak
 */
class PurchaseOrderAllocation extends Model
{
    protected $table = 'purchase_order_item_allocations';

    protected $guarded = ['*'];

    protected $attributes = ['committed_amount' => '0', 'released_reserve_amount' => '0', 'invoiced_quantity' => '0', 'realized_amount' => '0'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'amount' => 'decimal:2', 'committed_amount' => 'decimal:2', 'released_reserve_amount' => 'decimal:2', 'invoiced_quantity' => 'decimal:4', 'realized_amount' => 'decimal:2'];
    }

    /**
     * Alokasi dari PO yang tidak dibatalkan. Memakai join agar lockForUpdate membaca data terbaru di semua tabelnya,
     * bukan potret lama transaksi REPEATABLE READ.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query, ?int $exceptOrderId = null): void
    {
        $query->select('purchase_order_item_allocations.*')
            ->join('purchase_order_items', 'purchase_order_items.id', '=', 'purchase_order_item_allocations.po_item_id')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->where('purchase_orders.status', '!=', OrderStatus::Cancelled)
            ->when($exceptOrderId, fn (Builder $other) => $other->where('purchase_orders.id', '!=', $exceptOrderId));
    }

    /** @return BelongsTo<PurchaseOrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id');
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** @return BelongsTo<PurchaseRequisitionItem, $this> */
    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisitionItem::class, 'pr_item_id');
    }
}
