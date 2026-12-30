<?php

namespace App\Domain\Approval\Models;

use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApproverType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @phpstan-require-extends Model */
trait DefinesApprover
{
    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approverLabel(): string
    {
        return match ($this->approver_type) {
            ApproverType::DivisionHead => __('Kepala divisi'),
            ApproverType::Role => (string) $this->role?->label,
            ApproverType::User => (string) $this->user?->name,
        };
    }
}
