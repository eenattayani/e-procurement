<?php

namespace App\Domain\Receiving\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Larangan bagi pembuat PO diperiksa SegregationOfDuties di setiap Action. Vendor hanya melihat penerimaan miliknya yang sudah disahkan. */
class ReceiptPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ReceiptsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::ReceiptsManage;
    }

    /** @param Receipt|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record !== null && $actor instanceof VendorUser) {
            return $actor->is_active && $record->posted_at !== null && $record->ownerVendorId() === $actor->vendor_id;
        }

        return $record !== null && parent::view($actor, $record);
    }

    /** @param Receipt|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record !== null && $record->status === ReceiptStatus::Draft;
    }

    /** Pemeriksaan, pengesahan, retur, dan pembatalan. Status yang diizinkan diperiksa setiap Action. */
    public function manage(Authenticatable $actor, Receipt $record): bool
    {
        return $this->canManage($actor);
    }
}
