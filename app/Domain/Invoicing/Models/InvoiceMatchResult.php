<?php

namespace App\Domain\Invoicing\Models;

use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Hasil pencocokan terakhir satu baris invoice (PRD 4.7).
 *
 * @property int $id
 * @property int $invoice_item_id
 * @property string $quantity_billable Diterima baik dikurangi yang sudah ditagih
 * @property string $quantity_variance Kelebihan jumlah, nol bila tidak ada
 * @property string $price_variance Harga invoice dikurangi harga PO
 * @property bool $is_matched
 * @property Carbon $checked_at
 */
class InvoiceMatchResult extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity_billable' => 'decimal:4', 'quantity_variance' => 'decimal:4', 'price_variance' => 'decimal:2', 'is_matched' => 'boolean', 'checked_at' => 'datetime'];
    }

    /** @return BelongsTo<InvoiceItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class, 'invoice_item_id');
    }

    public function summary(): string
    {
        $parts = [];

        if (Quantity::compare($this->quantity_variance, '0') > 0) {
            $parts[] = __('Jumlah lebih :quantity dari yang dapat ditagih (:billable)', ['quantity' => Quantity::format($this->quantity_variance), 'billable' => Quantity::format($this->quantity_billable)]);
        }

        if (! Money::of($this->price_variance)->equals(Money::zero())) {
            $parts[] = __('Harga satuan berselisih :amount dari PO', ['amount' => Money::of($this->price_variance)->format()]);
        }

        return $parts === [] ? __('Cocok') : implode('. ', $parts).($this->is_matched ? ' '.__('(dalam toleransi)') : '');
    }
}
