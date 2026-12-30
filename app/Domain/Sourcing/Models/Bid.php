<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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

    /** @return HasMany<BidEnvelope, $this> Satu, atau dua pada dua sampul */
    public function envelopes(): HasMany
    {
        return $this->hasMany(BidEnvelope::class)->orderBy('id');
    }

    /** @return BelongsTo<VendorUser, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(VendorUser::class, 'submitted_by');
    }

    /** @return Collection<int, BidEnvelope> Hanya sampul yang sudah dibuka. Yang masih tersegel tidak pernah ikut */
    public function openedEnvelopes(): Collection
    {
        return $this->envelopes->toBase()->filter(fn (BidEnvelope $envelope): bool => $envelope->opened_at !== null)->values();
    }

    /** @return Collection<int, BidItemPrice> */
    public function openedPrices(): Collection
    {
        return $this->openedEnvelopes()->flatMap(fn (BidEnvelope $envelope) => $envelope->prices);
    }

    /** @return Collection<int, PrivateFile> */
    public function openedFiles(): Collection
    {
        return $this->openedEnvelopes()->flatMap(fn (BidEnvelope $envelope) => $envelope->files);
    }

    /** Harga peserta ini sudah boleh dibaca. */
    public function isPriceOpened(): bool
    {
        return $this->openedEnvelopes()->contains(fn (BidEnvelope $envelope): bool => $envelope->kind->hasPrices());
    }

    public function deliveryDays(): ?int
    {
        return $this->openedEnvelopes()->map(fn (BidEnvelope $envelope): ?int => $envelope->delivery_days)->first(fn (?int $days): bool => $days !== null);
    }

    public function validUntil(): ?CarbonImmutable
    {
        return $this->openedEnvelopes()->map(fn (BidEnvelope $envelope): ?CarbonImmutable => $envelope->valid_until)->first(fn (?CarbonImmutable $date): bool => $date !== null);
    }

    public function openedNote(): ?string
    {
        return $this->openedEnvelopes()->map(fn (BidEnvelope $envelope): ?string => $envelope->note)->filter()->implode("\n") ?: null;
    }

    public function ownerVendorId(): int
    {
        return $this->participant()->firstOrFail()->vendor_id;
    }
}
