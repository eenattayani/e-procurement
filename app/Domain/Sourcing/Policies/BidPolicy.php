<?php

namespace App\Domain\Sourcing\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Sebelum dibuka, penawaran dan berkasnya hanya dapat dilihat vendor pengirimnya. Tidak ada pengecualian untuk peran mana pun (PRD 4.6). */
class BidPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::SourcingView;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser && $actor->is_active;
    }

    /** @param Bid|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null) {
            return false;
        }

        if ($actor instanceof VendorUser) {
            return $actor->is_active && $record->ownerVendorId() === $actor->vendor_id && Gate::forUser($actor)->allows('view', $record->round()->firstOrFail()->package()->firstOrFail());
        }

        $package = $record->round()->firstOrFail()->package()->firstOrFail();

        return $record->envelopes()->whereNotNull('opened_at')->exists() && Gate::forUser($actor)->allows('view', $package);
    }
}
