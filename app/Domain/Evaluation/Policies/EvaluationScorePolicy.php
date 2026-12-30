<?php

namespace App\Domain\Evaluation\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Nilai evaluator lain baru terlihat setelah evaluasi dikunci, agar penilaian tidak saling memengaruhi. */
class EvaluationScorePolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::EvaluationScore;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, Permission::SourcingView) || parent::viewAny($actor);
    }

    /** @param EvaluationScore|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        $member = $record?->member()->with('package')->first();

        if ($member === null || ! Gate::forUser($actor)->allows('view', $member->package)) {
            return false;
        }

        return $member->user_id === $actor->getKey() || $member->package?->evaluation_locked_at !== null;
    }
}
