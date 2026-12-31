<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Models\Contract;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Tendering\Enums\GuaranteeStatus;
use App\Domain\Tendering\Enums\GuaranteeType;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\Auditable;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Catatan jaminan penawaran milik peserta atau jaminan pelaksanaan milik pemenang.
 *
 * @property int $id
 * @property int|null $package_id
 * @property int|null $contract_id Hanya untuk jaminan yang dicatat langsung pada kontrak
 * @property GuaranteeType $type
 * @property string $issuer
 * @property string $number
 * @property string $amount
 * @property CarbonImmutable $valid_until
 * @property GuaranteeStatus $status
 * @property int $recorded_by
 * @property string|null $status_note
 * @property int|null $settled_by
 * @property Carbon|null $settled_at
 */
class Guarantee extends Model
{
    use Auditable;

    protected $fillable = ['type', 'issuer', 'number', 'amount', 'valid_until'];

    protected $attributes = ['contract_id' => null, 'status_note' => null, 'settled_by' => null, 'settled_at' => null];

    protected function casts(): array
    {
        return ['type' => GuaranteeType::class, 'amount' => 'decimal:2', 'valid_until' => 'immutable_date:Y-m-d', 'status' => GuaranteeStatus::class, 'settled_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return MorphTo<Model, $this> */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    public function vendor(): ?Vendor
    {
        return $this->owner instanceof SourcingParticipant || $this->owner instanceof Award || $this->owner instanceof Contract ? $this->owner->vendor : null;
    }

    public function isExpired(string $today): bool
    {
        return $this->status === GuaranteeStatus::Active && $this->valid_until->toDateString() < $today;
    }

    protected function auditedAttributes(): array
    {
        return ['package_id', 'contract_id', ...$this->fillable, 'status', 'status_note'];
    }
}
