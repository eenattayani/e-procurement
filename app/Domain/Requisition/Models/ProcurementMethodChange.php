<?php

namespace App\Domain\Requisition\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Requisition\Actions\ResolveMethodChange;
use App\Domain\Requisition\Enums\MethodChangeStatus;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Support\Audit\Auditable;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Usulan mengganti metode default. Baru berlaku setelah disetujui (PRD 3).
 *
 * @property int $id
 * @property int $requisition_id
 * @property ProcurementMethod $from_method
 * @property ProcurementMethod $to_method
 * @property string $reason
 * @property MethodChangeStatus $status
 * @property int $requested_by
 * @property Carbon|null $decided_at
 * @property PurchaseRequisition $requisition
 */
class ProcurementMethodChange extends Model implements Approvable
{
    use Auditable, HasApprovals;

    protected $fillable = ['from_method', 'to_method', 'reason'];

    protected function casts(): array
    {
        return ['from_method' => ProcurementMethod::class, 'to_method' => ProcurementMethod::class, 'status' => MethodChangeStatus::class, 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<PurchaseRequisition, $this> */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'requisition_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** PR dikunci lebih dulu, sama seperti pembatalan PR. */
    public function lockForApproval(): static
    {
        PurchaseRequisition::query()->lockForUpdate()->findOrFail($this->requisition_id);

        return static::query()->lockForUpdate()->findOrFail($this->id);
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::MethodChange;
    }

    public function approvalSubject(): string
    {
        return "{$this->requisition->number} - {$this->from_method->label()} ".__('menjadi')." {$this->to_method->label()}";
    }

    public function approvalAmount(): string
    {
        return Money::of($this->requisition->estimated_total)->amount;
    }

    public function approvalDivisionId(): int
    {
        return $this->requisition->division_id;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->requested_by, $this->requisition->requester_id];
    }

    public function approvalDetails(): array
    {
        return [
            __('PR') => "{$this->requisition->number} - {$this->requisition->title}",
            __('Metode saat ini') => $this->from_method->label(),
            __('Metode yang diusulkan') => $this->to_method->label(),
            __('Alasan') => $this->reason,
            __('Pengusul') => (string) $this->requestedBy?->name,
        ];
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ResolveMethodChange::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ResolveMethodChange::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        throw new BusinessRuleException(__('Usulan metode hanya dapat disetujui atau ditolak.'));
    }

    protected function auditedAttributes(): array
    {
        return ['requisition_id', ...$this->fillable, 'status', 'requested_by'];
    }
}
