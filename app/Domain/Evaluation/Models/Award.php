<?php

namespace App\Domain\Evaluation\Models;

use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Bagian satu pemenang dalam sebuah usulan. Usulan yang ditolak tetap tersimpan sebagai riwayat.
 *
 * @property int $id
 * @property int $package_id
 * @property int $vendor_id
 * @property int $proposal
 * @property string $total Setelah diskon, sebelum pajak
 * @property string|null $reason_not_first
 * @property AwardStatus $status
 * @property int $proposed_by
 * @property Carbon|null $decided_at
 */
class Award extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['reason_not_first' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['proposal' => 'integer', 'total' => 'decimal:2', 'status' => AwardStatus::class, 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<AwardItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(AwardItem::class)->orderBy('id');
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}
