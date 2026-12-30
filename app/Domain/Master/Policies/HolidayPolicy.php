<?php

namespace App\Domain\Master\Policies;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Hari libur tidak dirujuk dokumen lain, sehingga boleh dihapus. */
class HolidayPolicy extends MasterDataPolicy
{
    public function delete(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor);
    }
}
