<?php

namespace App\Domain\Receiving\Models;

use App\Domain\Administration\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Barang yang sudah diterima baik lalu dikembalikan. Tidak dapat diubah.
 *
 * @property int $id
 * @property int $receipt_item_id
 * @property string $quantity
 * @property string $reason
 * @property CarbonImmutable $returned_at
 * @property int $recorded_by
 */
class ReceiptReturn extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'returned_at' => 'immutable_date:Y-m-d'];
    }

    /** @return BelongsTo<ReceiptItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ReceiptItem::class, 'receipt_item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
