<?php

namespace App\Domain\Sourcing\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Sourcing\Models\BidEnvelope;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Setiap sampul punya segelnya sendiri. Sampul teknis yang terbuka tidak membuka berkas sampul harga. */
class BidEnvelopePolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::SourcingView;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return false;
    }

    /** @param BidEnvelope|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null) {
            return false;
        }

        return ($actor instanceof VendorUser || $record->opened_at !== null) && Gate::forUser($actor)->allows('view', $record->bid()->firstOrFail());
    }
}
