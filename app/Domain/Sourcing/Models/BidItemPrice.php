<?php

namespace App\Domain\Sourcing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Harga yang sudah dibuka. Tidak pernah diisi sebelum pembukaan.
 *
 * @property int $id
 * @property int $envelope_id
 * @property int $sourcing_item_id
 * @property string $quantity
 * @property string $unit_price
 * @property string $discount
 * @property string $total
 * @property string|null $note
 */
class BidItemPrice extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['note' => null];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'total' => 'decimal:2'];
    }

    /** @return BelongsTo<SourcingItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(SourcingItem::class, 'sourcing_item_id');
    }
}
