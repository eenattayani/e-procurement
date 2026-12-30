<?php

namespace App\Domain\Vendor\Policies;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class VendorContactPolicy extends VendorOwnedPolicy
{
    public function delete(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->update($actor, $record);
    }
}
