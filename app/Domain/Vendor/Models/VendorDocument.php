<?php

namespace App\Domain\Vendor\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Support\Audit\Auditable;
use App\Support\Files\PrivateFile;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Dokumen lama tetap berlaku sampai penggantinya diverifikasi.
 *
 * @property int $id
 * @property int $vendor_id
 * @property int $type_id
 * @property string $number
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable|null $expires_at
 * @property ReviewStatus $status
 * @property string $submitted_by_type
 * @property int $submitted_by_id
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property string|null $note
 * @property VendorDocumentType $type
 */
class VendorDocument extends Model implements BelongsToVendor
{
    use Auditable;

    protected $fillable = ['type_id', 'number', 'issued_at', 'expires_at'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_date:Y-m-d',
            'expires_at' => 'immutable_date:Y-m-d',
            'status' => ReviewStatus::class,
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<VendorDocumentType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(VendorDocumentType::class, 'type_id');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return MorphTo<Model, $this> */
    public function submittedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'submitted_by_type', 'submitted_by_id');
    }

    /** @return MorphOne<PrivateFile, $this> */
    public function file(): MorphOne
    {
        return $this->morphOne(PrivateFile::class, 'owner');
    }

    /** Dokumen masih sah pada tanggal berakhirnya. */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->toDateString() < self::today();
    }

    /** @param Builder<self> $query */
    public function scopeValid(Builder $query): void
    {
        $query->where('status', ReviewStatus::Verified)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', self::today()));
    }

    /** Hari ini menurut zona waktu pengaturan. */
    public static function today(): string
    {
        return now(app(Settings::class)->timezone())->toDateString();
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    protected function auditedAttributes(): array
    {
        return ['vendor_id', 'type_id', 'number', 'issued_at', 'expires_at', 'status', 'verified_by', 'note'];
    }
}
