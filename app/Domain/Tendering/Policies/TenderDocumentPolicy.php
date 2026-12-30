<?php

namespace App\Domain\Tendering\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Addendum dan berita acara aanwijzing dibaca siapa pun yang boleh melihat tendernya, termasuk vendor. */
class TenderDocumentPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::SourcingView;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        $package = $record?->getRelationValue('package');

        return $package instanceof Model && Gate::forUser($actor)->allows('view', $package);
    }
}
