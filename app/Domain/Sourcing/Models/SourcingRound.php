<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\RoundType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satu putaran penawaran dengan batas waktu dan segelnya sendiri.
 *
 * @property int $id
 * @property int $package_id
 * @property int $sequence
 * @property RoundType $type
 * @property Carbon $deadline
 * @property string|null $note
 * @property int $created_by
 * @property Carbon|null $opened_at
 * @property int|null $opened_by
 */
class SourcingRound extends Model
{
    protected $fillable = ['sequence', 'type', 'deadline', 'note'];

    protected $attributes = ['note' => null, 'opened_at' => null, 'opened_by' => null];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'type' => RoundType::class, 'deadline' => 'datetime', 'opened_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsToMany<SourcingParticipant, $this> */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(SourcingParticipant::class, 'sourcing_round_participants', 'round_id', 'participant_id');
    }

    /** @return HasMany<Bid, $this> */
    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class, 'round_id');
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** Waktu server menjadi acuan (PRD 4.6). */
    public function isOpenForBids(): bool
    {
        return $this->opened_at === null && now()->lt($this->deadline);
    }

    /** Satu-satunya informasi penawaran yang boleh dilihat petugas sebelum pembukaan (K-14). */
    public function submittedCount(): int
    {
        return $this->bids()->where('status', BidStatus::Submitted)->count();
    }

    public function label(): string
    {
        return $this->type === RoundType::Initial ? $this->type->label() : __('Negosiasi :number', ['number' => $this->sequence - 1]);
    }
}
