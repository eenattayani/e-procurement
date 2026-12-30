<?php

namespace App\Domain\Approval\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** @phpstan-require-extends Model */
trait HasApprovals
{
    /** @return MorphMany<ApprovalRequest, $this> */
    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable');
    }

    public function approvalLines(): array
    {
        return [];
    }

    public function lockForApproval(): static
    {
        return static::query()->lockForUpdate()->findOrFail($this->getKey());
    }
}
