<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Sourcing\Enums\ParticipantStatus;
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
 * @property ParticipantStatus $status
 * @property Carbon|null $invited_at
 * @property Carbon|null $registered_at
 * @property int|null $registered_by
 */
class SourcingParticipant extends Model implements BelongsToVendor
{
    use Auditable;

    protected $fillable = ['vendor_id'];

    protected $attributes = ['status' => 'invited', 'invited_at' => null, 'registered_at' => null, 'registered_by' => null];

    protected function casts(): array
    {
        return ['status' => ParticipantStatus::class, 'invited_at' => 'datetime', 'registered_at' => 'datetime'];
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
        return ['package_id', 'vendor_id', 'status'];
    }
}
