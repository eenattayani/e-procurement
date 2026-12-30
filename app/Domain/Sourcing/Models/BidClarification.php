<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Klarifikasi penawaran antara petugas dan satu peserta setelah pembukaan. Peserta lain tidak melihatnya.
 *
 * @property int $id
 * @property int $package_id
 * @property int $participant_id
 * @property string $question
 * @property int $asked_by
 * @property string|null $answer
 * @property int|null $answered_by
 * @property Carbon|null $answered_at
 */
class BidClarification extends Model implements BelongsToVendor
{
    protected $fillable = ['question'];

    protected $attributes = ['answer' => null, 'answered_by' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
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

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    /** @return BelongsTo<VendorUser, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(VendorUser::class, 'answered_by');
    }

    public function ownerVendorId(): int
    {
        return $this->participant()->firstOrFail()->vendor_id;
    }
}
