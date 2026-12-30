<?php

namespace App\Domain\Ordering\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Salinan isi PO saat disetujui. Isinya tidak pernah diubah.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property string|null $reason
 * @property Carbon|null $approved_at
 * @property Carbon|null $sent_at
 */
class PurchaseOrderVersion extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['reason' => null, 'sent_at' => null];

    protected function casts(): array
    {
        return ['version' => 'integer', 'snapshot' => 'array', 'approved_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
