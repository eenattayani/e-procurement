<?php

namespace App\Domain\Receiving\Models;

use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Support\Audit\Auditable;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $receipt_id
 * @property int $po_item_id
 * @property string $quantity_received Datang
 * @property string $quantity_accepted Diterima baik, dasar tagihan
 * @property string $quantity_rejected
 * @property string $quantity_returned
 * @property string|null $nonconformity
 */
class ReceiptItem extends Model
{
    use Auditable;

    protected $fillable = [];

    protected $attributes = ['quantity_rejected' => '0', 'quantity_returned' => '0', 'nonconformity' => null];

    protected function casts(): array
    {
        return ['quantity_received' => 'decimal:4', 'quantity_accepted' => 'decimal:4', 'quantity_rejected' => 'decimal:4', 'quantity_returned' => 'decimal:4'];
    }

    /** @return BelongsTo<Receipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /** @return BelongsTo<PurchaseOrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id');
    }

    /** @return HasMany<ReceiptReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(ReceiptReturn::class)->orderBy('id');
    }

    /** Diterima baik setelah dikurangi retur. */
    public function kept(): string
    {
        return Quantity::subtract($this->quantity_accepted, $this->quantity_returned);
    }

    protected function auditedAttributes(): array
    {
        return ['receipt_id', 'po_item_id', 'quantity_received', 'quantity_accepted', 'quantity_rejected', 'quantity_returned', 'nonconformity'];
    }
}
