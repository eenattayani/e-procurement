<?php

namespace App\Domain\Vendor\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $vendor_id
 * @property string $name
 * @property string|null $position
 * @property string|null $email
 * @property string|null $phone
 */
class VendorContact extends Model implements BelongsToVendor
{
    use Auditable;

    protected $fillable = ['name', 'position', 'email', 'phone'];

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    protected function auditedAttributes(): array
    {
        return ['vendor_id', ...$this->fillable];
    }
}
