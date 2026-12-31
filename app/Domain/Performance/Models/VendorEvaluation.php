<?php

namespace App\Domain\Performance\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Performance\Actions\FinalizeVendorEvaluation;
use App\Domain\Performance\Actions\ReturnVendorEvaluation;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Enums\Grade;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\Auditable;
use App\Support\Money\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Scorecard satu vendor untuk satu periode. Penilaian internal, tidak pernah tampil di portal vendor.
 *
 * @property int $id
 * @property int $vendor_id
 * @property string $period
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property EvaluationStatus $status
 * @property string|null $total_score Terisi setelah semua kriteria dinilai
 * @property Grade|null $grade
 * @property string|null $recommendation Catatan penilai
 * @property int $created_by
 * @property int $assessed_by Yang terakhir mengubah nilai
 * @property Carbon|null $submitted_at
 * @property Carbon|null $finalized_at
 */
class VendorEvaluation extends Model implements Approvable
{
    use Auditable, HasApprovals;

    protected $fillable = ['recommendation'];

    protected $attributes = ['total_score' => null, 'grade' => null, 'recommendation' => null, 'submitted_at' => null, 'finalized_at' => null];

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date:Y-m-d', 'period_end' => 'immutable_date:Y-m-d', 'status' => EvaluationStatus::class,
            'total_score' => 'decimal:4', 'grade' => Grade::class, 'submitted_at' => 'datetime', 'finalized_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    /** @return HasMany<VendorEvaluationScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(VendorEvaluationScore::class, 'evaluation_id')->orderBy('sequence');
    }

    /** @param Builder<self> $query */
    public function scopeFinal(Builder $query): void
    {
        $query->where('status', EvaluationStatus::Final);
    }

    public function periodLabel(): string
    {
        return EvaluationPeriod::parse($this->period)->label();
    }

    /** Penilaian final terdekat sebelum periode ini, untuk melihat perubahan. */
    public function previousFinal(): ?self
    {
        return self::query()->scopes('final')->where('vendor_id', $this->vendor_id)->where('period_end', '<', $this->period_start->toDateString())->orderByDesc('period_end')->first();
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::VendorEvaluation;
    }

    public function approvalSubject(): string
    {
        return "{$this->vendor?->name} - {$this->periodLabel()}";
    }

    public function approvalAmount(): string
    {
        return '0.00';
    }

    public function approvalDivisionId(): ?int
    {
        return null;
    }

    public function approvalCreatorIds(): array
    {
        return array_values(array_unique([$this->created_by, $this->assessed_by]));
    }

    public function approvalDetails(): array
    {
        return array_filter([
            __('Vendor') => (string) $this->vendor?->name,
            __('Periode') => $this->periodLabel(),
            __('Nilai akhir') => $this->total_score === null ? '' : Quantity::score($this->total_score),
            __('Grade') => (string) $this->grade?->label(),
            __('Penilai') => (string) $this->assessor?->name,
            __('Rincian') => $this->scores()->get()->map(fn (VendorEvaluationScore $row): string => "{$row->name} ".($row->score === null ? '-' : Quantity::score($row->score)))->implode(', '),
            __('Catatan') => (string) $this->recommendation,
        ]);
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(FinalizeVendorEvaluation::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ReturnVendorEvaluation::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(ReturnVendorEvaluation::class)->execute($request, $this);
    }

    protected function auditedAttributes(): array
    {
        return ['vendor_id', 'period', 'status', 'total_score', 'grade', 'recommendation'];
    }
}
