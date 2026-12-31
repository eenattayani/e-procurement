<?php

namespace App\Domain\Invoicing\Models;

use App\Domain\Ordering\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $invoice_id
 * @property int $po_item_id
 * @property string $quantity
 * @property string $unit_price
 * @property string $discount
 * @property string $line_total Setelah diskon, sebelum pajak
 * @property string $tax_amount
 */
class InvoiceItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'line_total' => 'decimal:2', 'tax_amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<PurchaseOrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id');
    }

    /** @return HasOne<InvoiceMatchResult, $this> */
    public function match(): HasOne
    {
        return $this->hasOne(InvoiceMatchResult::class);
    }
}
