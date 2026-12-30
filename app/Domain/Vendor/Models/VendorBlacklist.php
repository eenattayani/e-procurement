<?php

namespace App\Domain\Vendor\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Support\Audit\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $vendor_id
 * @property string $reason
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property BlacklistStatus $status
 * @property int $proposed_by
 */
class VendorBlacklist extends Model
{
    use Auditable;

    protected $fillable = ['reason', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_date:Y-m-d', 'ends_at' => 'immutable_date:Y-m-d', 'status' => BlacklistStatus::class];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    protected function auditedAttributes(): array
    {
        return ['vendor_id', 'reason', 'starts_at', 'ends_at', 'status', 'proposed_by'];
    }
}
