<?php

namespace App\Domain\Approval\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Enums\ApproverType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Salinan tingkat dari matriks. Orangnya dicari saat keputusan dibuat.
 *
 * @property int $id
 * @property int $request_id
 * @property int $sequence
 * @property ApproverType $approver_type
 * @property int|null $role_id
 * @property int|null $user_id
 * @property int $sla_days
 * @property ApprovalStepStatus $status
 * @property int|null $acted_by
 * @property int|null $on_behalf_of_id
 * @property Carbon|null $acted_at
 * @property Carbon|null $due_at
 * @property Carbon|null $reminded_at
 * @property string|null $note
 */
class ApprovalStep extends Model
{
    use DefinesApprover;

    /** Hanya ditulis oleh Action mesin approval. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'approver_type' => ApproverType::class,
            'sequence' => 'integer',
            'sla_days' => 'integer',
            'status' => ApprovalStepStatus::class,
            'acted_at' => 'datetime',
            'due_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ApprovalRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === ApprovalStepStatus::Pending && $this->due_at !== null && $this->due_at->isPast();
    }
}
