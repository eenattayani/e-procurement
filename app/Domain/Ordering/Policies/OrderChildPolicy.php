<?php

namespace App\Domain\Ordering\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Ordering\Models\PurchaseOrderVersion;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Mengikuti hak lihat PO. Vendor hanya membaca versi yang sudah dikirim, tidak pernah baris draft yang sedang direvisi. */
class OrderChildPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::OrdersView;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($actor instanceof VendorUser && ! ($record instanceof PurchaseOrderVersion && $record->sent_at !== null)) {
            return false;
        }

        $order = $record?->getRelationValue('purchaseOrder');

        return $order instanceof Model && Gate::forUser($actor)->allows('view', $order);
    }
}
