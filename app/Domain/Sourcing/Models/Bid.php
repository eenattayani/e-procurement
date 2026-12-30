<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Sengaja tidak memakai Auditable. Catatan audit per penawaran akan membocorkan pengirimnya sebelum pembukaan (K-14).
 *
 * @property int $id
 * @property int $round_id
 * @property int $participant_id
 * @property int $version
 * @property BidStatus $status
 * @property string $receipt_code
 * @property int $submitted_by
 * @property Carbon $submitted_at
 * @property string|null $ip_address
 */
class Bid extends Model implements BelongsToVendor
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'status' => BidStatus::class, 'submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(SourcingRound::class, 'round_id');
    }

    /** @return BelongsTo<SourcingParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(SourcingParticipant::class, 'participant_id');
    }

    /** @return HasOne<BidEnvelope, $this> */
    public function envelope(): HasOne
    {
        return $this->hasOne(BidEnvelope::class);
    }

    /** @return BelongsTo<VendorUser, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(VendorUser::class, 'submitted_by');
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    public function ownerVendorId(): int
    {
        return $this->participant()->firstOrFail()->vendor_id;
    }
}
