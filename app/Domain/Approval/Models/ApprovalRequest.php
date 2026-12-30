<?php

namespace App\Domain\Approval\Models;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Satu putaran persetujuan. Revisi menutup putaran ini dan membuat putaran baru dari tingkat pertama.
 *
 * @property int $id
 * @property ApprovalDocumentType $document_type
 * @property string $approvable_type
 * @property int $approvable_id
 * @property int $cycle
 * @property string $subject
 * @property string $amount
 * @property int|null $division_id
 * @property ApprovalStatus $status
 * @property array<string, mixed> $rule_snapshot
 * @property list<int> $excluded_user_ids
 * @property int $submitted_by
 * @property Carbon|null $decided_at
 */
class ApprovalRequest extends Model
{
    /** Hanya ditulis oleh Action mesin approval. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'document_type' => ApprovalDocumentType::class,
            'cycle' => 'integer',
            'amount' => 'decimal:2',
            'status' => ApprovalStatus::class,
            'rule_snapshot' => 'array',
            'excluded_user_ids' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return HasMany<ApprovalStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class, 'request_id')->with(['role', 'user'])->orderBy('sequence');
    }

    /** @return HasOne<ApprovalStep, $this> */
    public function currentStep(): HasOne
    {
        return $this->hasOne(ApprovalStep::class, 'request_id')->where('status', ApprovalStepStatus::Pending);
    }
}
