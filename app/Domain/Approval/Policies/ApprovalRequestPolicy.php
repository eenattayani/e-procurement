<?php

namespace App\Domain\Approval\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Permintaan persetujuan dibuat dan diputuskan lewat Action, tidak pernah diubah langsung. */
class ApprovalRequestPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ApprovalsViewAll;
    }

    /** Kotak masuk milik setiap akun internal. Isinya dibatasi oleh query. */
    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof User && $actor->is_active;
    }

    /** @param ApprovalRequest|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if (! $actor instanceof User || ! $actor->is_active || $record === null) {
            return false;
        }

        $document = $record->approvable;

        return $record->submitted_by === $actor->id
            || $this->allows($actor, Permission::ApprovalsViewAll)
            || ($document !== null && (app(ApprovalInbox::class)->involves($actor, $document) || Gate::forUser($actor)->allows('view', $document)));
    }

    public function decide(Authenticatable $actor, ApprovalRequest $record): bool
    {
        $step = $record->currentStep;

        return $actor instanceof User && $step !== null && app(ApprovalInbox::class)->capacity($actor, $step) !== null;
    }
}
