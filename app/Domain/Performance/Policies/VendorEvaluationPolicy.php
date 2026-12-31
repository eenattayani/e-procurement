<?php

namespace App\Domain\Performance\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Penilaian internal. Akun vendor selalu ditolak. */
class VendorEvaluationPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::PerformanceView;
    }

    protected function managePermission(): Permission
    {
        return Permission::PerformanceManage;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return parent::view($actor, $record)
            || ($record !== null && $actor instanceof User && $actor->is_active && app(ApprovalInbox::class)->involves($actor, $record));
    }

    /** @param VendorEvaluation|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record !== null && $record->status === EvaluationStatus::Draft;
    }
}
