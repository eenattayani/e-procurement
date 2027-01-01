<?php

namespace App\Domain\Requisition\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Policies\DivisionScopedPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class PurchaseRequisitionPolicy extends DivisionScopedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::RequisitionsView;
    }

    protected function viewAllPermission(): Permission
    {
        return Permission::RequisitionsViewAll;
    }

    protected function managePermission(): Permission
    {
        return Permission::RequisitionsCreate;
    }

    /** @param PurchaseRequisition|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if (parent::view($actor, $record)) {
            return true;
        }

        return $record !== null && $actor instanceof User && $actor->is_active
            && ($record->requester_id === $actor->id || app(ApprovalInbox::class)->involves($actor, $record));
    }

    /**
     * PR hanya dapat diubah pemohonnya, saat draft atau diminta revisi (M03).
     *
     * @param  PurchaseRequisition|null  $record
     */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $this->canManage($actor) && $record !== null && $record->requester_id === $actor->getKey() && $record->status->isEditable();
    }

    /** Draft dibatalkan pemohon. PR yang disetujui juga dapat dibatalkan tim pengadaan. */
    public function cancel(Authenticatable $actor, PurchaseRequisition $record): bool
    {
        $isRequester = $this->canManage($actor) && $record->requester_id === $actor->getKey();

        return in_array(RequisitionStatus::Cancelled, $record->status->allowedTransitions(), true)
            && ($isRequester || ($record->status === RequisitionStatus::Approved && $this->allows($actor, Permission::RequisitionsProcess)));
    }

    public function closeRemainder(Authenticatable $actor, PurchaseRequisition $record): bool
    {
        return $this->allows($actor, Permission::RequisitionsProcess) && $record->status->canCloseRemainder();
    }

    public function changeMethod(Authenticatable $actor, PurchaseRequisition $record): bool
    {
        return $this->allows($actor, Permission::RequisitionsProcess) && $record->status === RequisitionStatus::Approved;
    }
}
