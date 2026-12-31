<?php

namespace App\Domain\Receiving\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

class ReceiptChildPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ReceiptsView;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        $receipt = $record?->getRelationValue('receipt') ?? $record?->getRelationValue('item')?->receipt;

        return $receipt instanceof Model && Gate::forUser($actor)->allows('view', $receipt);
    }
}
