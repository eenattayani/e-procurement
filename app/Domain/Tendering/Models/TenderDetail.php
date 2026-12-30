<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Data paket yang hanya dimiliki tender.
 *
 * @property int $id
 * @property int $package_id
 * @property int $objection_days Hari kerja. Nol berarti tanpa masa sanggah
 * @property Carbon|null $announced_at
 * @property Carbon|null $objection_ends_at
 * @property Carbon|null $completed_at
 */
class TenderDetail extends Model
{
    use Auditable;

    protected $fillable = ['objection_days'];

    protected $attributes = ['announced_at' => null, 'objection_ends_at' => null, 'completed_at' => null];

    protected function casts(): array
    {
        return ['objection_days' => 'integer', 'announced_at' => 'datetime', 'objection_ends_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** Waktu server menjadi acuan, sama seperti batas penawaran. */
    public function acceptsObjections(): bool
    {
        return $this->objection_ends_at !== null && now()->lt($this->objection_ends_at);
    }

    protected function auditedAttributes(): array
    {
        return ['package_id', 'objection_days'];
    }
}
