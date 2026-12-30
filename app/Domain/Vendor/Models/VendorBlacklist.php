<?php

namespace App\Domain\Vendor\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Vendor\Actions\ResolveVendorBlacklist;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Support\Audit\Auditable;
use App\Support\Exceptions\BusinessRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $vendor_id
 * @property string $reason
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property BlacklistStatus $status
 * @property int $proposed_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $lifted_at
 * @property Vendor $vendor
 */
class VendorBlacklist extends Model implements Approvable
{
    use Auditable, HasApprovals;

    protected $fillable = ['reason', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_date:Y-m-d', 'ends_at' => 'immutable_date:Y-m-d', 'status' => BlacklistStatus::class, 'approved_at' => 'datetime', 'lifted_at' => 'datetime'];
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

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Vendor dikunci lebih dulu, sama seperti semua Action vendor. */
    public function lockForApproval(): static
    {
        Vendor::query()->lockForUpdate()->findOrFail($this->vendor_id);

        return static::query()->lockForUpdate()->findOrFail($this->id);
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::VendorBlacklist;
    }

    public function approvalSubject(): string
    {
        return "{$this->vendor->number} - {$this->vendor->name}";
    }

    public function approvalAmount(): string
    {
        return '0';
    }

    public function approvalDivisionId(): ?int
    {
        return null;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->proposed_by];
    }

    public function approvalDetails(): array
    {
        return [
            __('Vendor') => $this->approvalSubject(),
            __('Alasan') => $this->reason,
            __('Mulai berlaku') => $this->starts_at->format('d/m/Y'),
            __('Berlaku sampai') => $this->ends_at?->format('d/m/Y') ?? __('Tanpa batas'),
            __('Pengusul') => (string) $this->proposer?->name,
        ];
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ResolveVendorBlacklist::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ResolveVendorBlacklist::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        throw new BusinessRuleException(__('Usulan blacklist hanya dapat disetujui atau ditolak.'));
    }

    protected function auditedAttributes(): array
    {
        return ['vendor_id', 'reason', 'starts_at', 'ends_at', 'status', 'proposed_by'];
    }
}
