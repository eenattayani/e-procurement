<?php

namespace App\Support\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Dokumen milik divisi. Izin lihat biasa hanya berlaku untuk divisi sendiri. */
abstract class DivisionScopedPolicy extends InternalPolicy
{
    abstract protected function viewAllPermission(): Permission;

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, $this->viewPermission()) || $this->allows($actor, $this->viewAllPermission());
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->allows($actor, $this->viewAllPermission())
            || ($record !== null && $this->allows($actor, $this->viewPermission()) && $this->isOwnDivision($actor, $record));
    }

    protected function isOwnDivision(Authenticatable $actor, Model $record): bool
    {
        return $actor instanceof User && $actor->division_id !== null && $record->getAttribute('division_id') === $actor->division_id;
    }
}
