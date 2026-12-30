<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $package_id
 * @property int $vendor_id
 * @property Carbon|null $invited_at
 */
class SourcingParticipant extends Model implements BelongsToVendor
{
    use Auditable;

    protected $fillable = ['vendor_id'];

    protected $attributes = ['invited_at' => null];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime'];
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

    /** @return HasMany<Bid, $this> */
    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class, 'participant_id');
    }

    /** @return HasMany<EvaluationResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(EvaluationResult::class, 'participant_id');
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    protected function auditedAttributes(): array
    {
        return ['package_id', 'vendor_id'];
    }
}
