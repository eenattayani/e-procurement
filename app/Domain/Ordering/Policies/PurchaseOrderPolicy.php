<?php

namespace App\Domain\Ordering\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Petugas melihat lewat izin, penyetuju lewat tingkat approval, dan vendor hanya PO miliknya yang sudah dikirim. */
class PurchaseOrderPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::OrdersView;
    }

    protected function managePermission(): Permission
    {
        return Permission::OrdersManage;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser ? $actor->is_active : parent::viewAny($actor);
    }

    /** @param PurchaseOrder|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null) {
            return false;
        }

        if ($actor instanceof VendorUser) {
            return $actor->is_active && $record->vendor_id === $actor->vendor_id && $record->sent_at !== null;
        }

        return parent::view($actor, $record) || ($actor instanceof User && $actor->is_active && app(ApprovalInbox::class)->involves($actor, $record));
    }

    /** @param PurchaseOrder|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record !== null && $record->status === OrderStatus::Draft;
    }

    /** Mengirim, merevisi, dan membatalkan. Status yang diizinkan diperiksa setiap Action. */
    public function manage(Authenticatable $actor, PurchaseOrder $record): bool
    {
        return $this->canManage($actor);
    }

    public function acknowledge(Authenticatable $actor, PurchaseOrder $record): bool
    {
        return $actor instanceof VendorUser && $this->view($actor, $record);
    }
}
