<?php

namespace App\Domain\Ordering\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\Auditable;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Penawaran yang diterima petugas untuk pembelian langsung (K-11).
 *
 * @property int $id
 * @property int $requisition_id
 * @property int $vendor_id
 * @property string $amount
 * @property CarbonImmutable $quoted_at
 * @property string|null $note
 * @property int $recorded_by
 */
class DirectQuote extends Model
{
    use Auditable;

    protected $fillable = ['vendor_id', 'amount', 'quoted_at', 'note'];

    protected $attributes = ['note' => null];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'quoted_at' => 'immutable_date:Y-m-d'];
    }

    /** @return BelongsTo<PurchaseRequisition, $this> */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return MorphOne<PrivateFile, $this> */
    public function file(): MorphOne
    {
        return $this->morphOne(PrivateFile::class, 'owner');
    }

    protected function auditedAttributes(): array
    {
        return ['requisition_id', ...$this->fillable];
    }
}
