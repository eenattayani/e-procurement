<?php

namespace App\Domain\Vendor\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Support\Audit\Auditable;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Rekening lama tetap berlaku sampai rekening baru diverifikasi Finance.
 *
 * @property int $id
 * @property int $vendor_id
 * @property string $bank_name
 * @property string|null $branch
 * @property string $account_number
 * @property string $account_last_four
 * @property string $account_holder
 * @property ReviewStatus $status
 * @property string $submitted_by_type
 * @property int $submitted_by_id
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property string|null $note
 */
class VendorBankAccount extends Model implements BelongsToVendor
{
    use Auditable;

    protected $fillable = ['bank_name', 'branch', 'account_number', 'account_holder'];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return ['account_number' => 'encrypted', 'status' => ReviewStatus::class, 'verified_at' => 'datetime'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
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

    public function maskedNumber(): string
    {
        return '•••• '.$this->account_last_four;
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    protected function auditedAttributes(): array
    {
        return ['vendor_id', 'bank_name', 'branch', 'account_last_four', 'account_holder', 'status', 'verified_by', 'note'];
    }
}
