<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Domain\Tendering\Enums\OpeningStatus;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;

/**
 * Pembukaan satu jenis sampul pada satu putaran (K-12). Berita acaranya dibuat otomatis dan tidak dapat diubah.
 *
 * @property int $id
 * @property int $package_id
 * @property int $round_id
 * @property EnvelopeKind $envelope_kind
 * @property OpeningStatus $status
 * @property Carbon|null $opened_at
 */
class BidOpening extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['opened_at' => null];

    protected function casts(): array
    {
        return ['envelope_kind' => EnvelopeKind::class, 'status' => OpeningStatus::class, 'opened_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsTo<SourcingRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(SourcingRound::class, 'round_id');
    }

    /** @return HasMany<BidOpeningConfirmation, $this> */
    public function confirmations(): HasMany
    {
        return $this->hasMany(BidOpeningConfirmation::class, 'opening_id')->orderBy('id');
    }

    /** @return MorphOne<PrivateFile, $this> */
    public function minutes(): MorphOne
    {
        return $this->morphOne(PrivateFile::class, 'owner');
    }
}
