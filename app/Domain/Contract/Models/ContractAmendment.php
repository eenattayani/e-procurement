<?php

namespace App\Domain\Contract\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Approval\Models\ProvidesApprovalFiles;
use App\Domain\Contract\Actions\ApplyContractAmendment;
use App\Domain\Contract\Actions\RejectContractAmendment;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Support\Audit\Auditable;
use App\Support\Files\PrivateFile;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perubahan nilai atau masa berlaku. Tidak memiliki draft: diajukan langsung, lalu berlaku atau ditolak.
 *
 * @property int $id
 * @property int $contract_id
 * @property int $number
 * @property string $value_change Bertanda
 * @property CarbonImmutable|null $new_ends_at
 * @property string $previous_value
 * @property CarbonImmutable $previous_ends_at
 * @property string $reason
 * @property AmendmentStatus $status
 * @property Carbon|null $decided_at
 * @property int $created_by
 */
class ContractAmendment extends Model implements Approvable, ProvidesApprovalFiles
{
    use Auditable, HasApprovals;

    protected $fillable = ['value_change', 'new_ends_at', 'reason'];

    protected $attributes = ['value_change' => '0', 'new_ends_at' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'value_change' => 'decimal:2', 'new_ends_at' => 'immutable_date:Y-m-d', 'previous_value' => 'decimal:2',
            'previous_ends_at' => 'immutable_date:Y-m-d', 'status' => AmendmentStatus::class, 'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    public function newValue(): Money
    {
        return Money::of($this->previous_value)->add(Money::of($this->value_change));
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::ContractAmendment;
    }

    public function approvalSubject(): string
    {
        return __(':contract - Addendum :number', ['contract' => "{$this->contract?->number} {$this->contract?->title}", 'number' => $this->number]);
    }

    /** Matriks melihat nilai kontrak setelah addendum, sehingga nilai besar tidak dapat dipecah lewat addendum kecil. */
    public function approvalAmount(): string
    {
        return $this->newValue()->amount;
    }

    public function approvalDivisionId(): ?int
    {
        return null;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->created_by];
    }

    public function approvalDetails(): array
    {
        return array_filter([
            __('Vendor') => (string) $this->contract?->vendor?->name,
            __('Alasan') => $this->reason,
            __('Nilai sekarang') => Money::of($this->previous_value)->format(),
            __('Perubahan nilai') => Money::of($this->value_change)->format(),
            __('Nilai setelah addendum') => $this->newValue()->format(),
            __('Berakhir sekarang') => $this->previous_ends_at->format('d/m/Y'),
            __('Berakhir setelah addendum') => (string) $this->new_ends_at?->format('d/m/Y'),
        ]);
    }

    public function approvalFiles(): Collection
    {
        return $this->files()->orderBy('id')->get()->toBase();
    }

    /** Kontrak dikunci lebih dulu, sama dengan urutan Action kontrak lainnya. */
    public function lockForApproval(): static
    {
        Contract::query()->whereKey($this->contract_id)->lockForUpdate()->firstOrFail();

        return static::query()->lockForUpdate()->findOrFail($this->id);
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ApplyContractAmendment::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(RejectContractAmendment::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(RejectContractAmendment::class)->execute($request, $this);
    }

    protected function auditedAttributes(): array
    {
        return ['contract_id', 'number', ...$this->fillable, 'status'];
    }
}
