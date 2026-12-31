<?php

namespace App\Domain\Invoicing\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Hanya vendor yang menyusun invoice. Akun internal melihatnya setelah diajukan. */
class InvoicePolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::InvoicesView;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser ? $actor->is_active : parent::viewAny($actor);
    }

    /** @param Invoice|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null) {
            return false;
        }

        if ($actor instanceof VendorUser) {
            return $actor->is_active && $record->vendor_id === $actor->vendor_id;
        }

        return $record->submitted_at !== null
            && (parent::view($actor, $record) || ($actor instanceof User && $actor->is_active && app(ApprovalInbox::class)->involves($actor, $record)));
    }

    /** Hak atas PO-nya diperiksa SaveInvoice. */
    public function create(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser && $actor->is_active;
    }

    /** @param Invoice|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $actor instanceof VendorUser && $record !== null && $this->view($actor, $record) && $record->status === InvoiceStatus::Draft;
    }

    /** Memeriksa, mengembalikan, menolak, dan mengajukan persetujuan. Status yang diizinkan diperiksa setiap Action. */
    public function verify(Authenticatable $actor, Invoice $record): bool
    {
        return $record->submitted_at !== null && $this->allows($actor, Permission::InvoicesVerify);
    }

    public function pay(Authenticatable $actor, Invoice $record): bool
    {
        return $record->submitted_at !== null && $this->allows($actor, Permission::InvoicesPay);
    }
}
