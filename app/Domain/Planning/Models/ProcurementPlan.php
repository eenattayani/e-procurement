<?php

namespace App\Domain\Planning\Models;

use App\Domain\Administration\Concerns\BelongsToDivision;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Planning\Actions\ActivatePlan;
use App\Domain\Planning\Actions\ReturnPlanToDraft;
use App\Domain\Planning\Enums\PlanStatus;
use App\Support\Audit\Auditable;
use App\Support\Imports\ImportBatch;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Rencana pengadaan tahunan satu divisi. Revisi membuat baris baru, dan yang lama tetap tersimpan.
 *
 * @property int $id
 * @property string|null $number
 * @property int $fiscal_year
 * @property int $division_id
 * @property int $revision
 * @property PlanStatus $status
 * @property string|null $notes
 * @property string|null $revision_reason
 * @property int $created_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $activated_at
 */
class ProcurementPlan extends Model implements Approvable
{
    use Auditable, BelongsToDivision, HasApprovals;

    protected $fillable = ['fiscal_year', 'notes'];

    protected $attributes = ['revision_reason' => null, 'submitted_at' => null, 'activated_at' => null];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer', 'revision' => 'integer', 'status' => PlanStatus::class,
            'submitted_at' => 'datetime', 'activated_at' => 'datetime',
        ];
    }

    public static function viewAllPermission(): Permission
    {
        return Permission::PlansViewAll;
    }

    /** @return HasMany<ProcurementPlanItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ProcurementPlanItem::class, 'plan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphMany<ImportBatch, $this> */
    public function imports(): MorphMany
    {
        return $this->morphMany(ImportBatch::class, 'target');
    }

    public function total(): Money
    {
        return Money::of((string) ($this->items()->sum('estimated_amount') ?: '0'));
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::ProcurementPlan;
    }

    public function approvalSubject(): string
    {
        return "{$this->number} - ".__('Rencana :division :year revisi :revision', [
            'division' => (string) $this->division?->name, 'year' => $this->fiscal_year, 'revision' => $this->revision,
        ]);
    }

    public function approvalAmount(): string
    {
        return $this->total()->amount;
    }

    public function approvalDivisionId(): int
    {
        return $this->division_id;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->created_by];
    }

    public function approvalDetails(): array
    {
        return array_filter([
            __('Divisi') => (string) $this->division?->name,
            __('Tahun') => (string) $this->fiscal_year,
            __('Revisi') => (string) $this->revision,
            __('Jumlah item') => (string) $this->items()->count(),
            __('Alasan revisi') => (string) $this->revision_reason,
        ]);
    }

    public function approvalLines(): array
    {
        return $this->items()->with('category')->orderBy('planned_month')->orderBy('id')->get()->toBase()->map(fn (ProcurementPlanItem $item): array => [
            'description' => "{$item->category?->name}: {$item->name}", 'quantity' => ProcurementPlanItem::months()[$item->planned_month], 'amount' => $item->estimated_amount,
        ])->all();
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ActivatePlan::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ReturnPlanToDraft::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(ReturnPlanToDraft::class)->execute($request, $this);
    }

    protected function auditedAttributes(): array
    {
        return ['number', 'fiscal_year', 'division_id', 'revision', 'status', 'notes', 'revision_reason'];
    }
}
