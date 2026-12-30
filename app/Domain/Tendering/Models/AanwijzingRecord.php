<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;

/**
 * Berita acara penjelasan tender. Daftar hadir hanya untuk petugas, karena menunjukkan siapa pesaingnya (PRD 4.6).
 *
 * @property int $id
 * @property int $package_id
 * @property Carbon $held_at
 * @property string $place
 * @property string $summary
 * @property int $recorded_by
 */
class AanwijzingRecord extends Model
{
    protected $fillable = ['held_at', 'place', 'summary'];

    protected function casts(): array
    {
        return ['held_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsToMany<SourcingParticipant, $this> */
    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(SourcingParticipant::class, 'aanwijzing_attendees', 'record_id', 'participant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return MorphOne<PrivateFile, $this> */
    public function minutes(): MorphOne
    {
        return $this->morphOne(PrivateFile::class, 'owner');
    }
}
