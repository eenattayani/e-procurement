<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Isi penawaran terenkripsi. Hanya SealedBidWriter yang menulis dan SealedBidReader yang membaca `ciphertext`.
 *
 * @property int $id
 * @property int $bid_id
 * @property EnvelopeKind $kind
 * @property string $ciphertext
 * @property string $ciphertext_sha256
 * @property Carbon|null $opened_at
 * @property int|null $delivery_days
 * @property CarbonImmutable|null $valid_until
 * @property string|null $note
 */
class BidEnvelope extends Model implements BelongsToVendor
{
    protected $guarded = ['*'];

    protected $hidden = ['ciphertext'];

    protected $attributes = ['opened_at' => null, 'delivery_days' => null, 'valid_until' => null, 'note' => null];

    protected function casts(): array
    {
        return ['kind' => EnvelopeKind::class, 'opened_at' => 'datetime', 'delivery_days' => 'integer', 'valid_until' => 'immutable_date:Y-m-d'];
    }

    /** @return BelongsTo<Bid, $this> */
    public function bid(): BelongsTo
    {
        return $this->belongsTo(Bid::class);
    }

    /** @return HasMany<BidItemPrice, $this> Kosong sampai sampul dibuka */
    public function prices(): HasMany
    {
        return $this->hasMany(BidItemPrice::class, 'envelope_id');
    }

    /** @return MorphMany<PrivateFile, $this> Milik sampulnya, sehingga berkas harga tidak ikut terbuka bersama berkas teknis */
    public function files(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    public function ownerVendorId(): int
    {
        return $this->bid()->firstOrFail()->ownerVendorId();
    }
}
