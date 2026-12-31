<?php

namespace App\Domain\Installation\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Installation\Enums\ImportType;
use App\Support\Imports\ImportBatch;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Impor milik sebuah dokumen mengikuti hak atas dokumennya. Impor data awal mengikuti hak membuat datanya. */
class ImportBatchPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::PlansView;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->create($actor) || $this->allows($actor, Permission::PlansView) || $this->allows($actor, Permission::PlansViewAll);
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $record instanceof ImportBatch && ($record->target === null
            ? $this->update($actor, $record)
            : Gate::forUser($actor)->allows('view', $record->target));
    }

    public function create(Authenticatable $actor): bool
    {
        return $actor instanceof User && $actor->is_active && ImportType::optionsFor($actor) !== [];
    }

    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $record instanceof ImportBatch && $actor instanceof User && $actor->is_active
            && ImportType::tryFrom($record->type)?->isAllowedFor($actor) === true;
    }
}
