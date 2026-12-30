<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Sanggahan satu peserta. Peserta lain tidak melihatnya.
 *
 * @property int $id
 * @property int $package_id
 * @property int $participant_id
 * @property string $content
 * @property ObjectionStatus $status
 * @property int $submitted_by
 * @property Carbon $submitted_at
 * @property string|null $response
 * @property int|null $responded_by
 * @property Carbon|null $responded_at
 */
class TenderObjection extends Model implements BelongsToVendor
{
    protected $fillable = ['content'];

    protected $attributes = ['response' => null, 'responded_by' => null, 'responded_at' => null];

    protected function casts(): array
    {
        return ['status' => ObjectionStatus::class, 'submitted_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsTo<SourcingParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(SourcingParticipant::class, 'participant_id');
    }

    /** @return BelongsTo<VendorUser, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(VendorUser::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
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
