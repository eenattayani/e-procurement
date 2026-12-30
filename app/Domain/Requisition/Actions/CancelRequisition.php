<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CancelApproval;
use App\Domain\Requisition\Enums\MethodChangeStatus;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\ProcurementMethodChange;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\RequisitionBudget;
use Illuminate\Support\Facades\Validator;

/** PR yang sudah disetujui melepas cadangan anggarannya. */
class CancelRequisition extends RequisitionAction
{
    public function __construct(private readonly RequisitionBudget $budget, private readonly CancelApproval $cancelApproval) {}

    public function execute(User $actor, PurchaseRequisition $requisition, ?string $reason): PurchaseRequisition
    {
        $this->authorize($actor, 'cancel', $requisition);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($actor, $requisition, $reason): PurchaseRequisition {
            $requisition = $this->lock($requisition);
            $wasApproved = $requisition->status === RequisitionStatus::Approved;
            $this->transition($requisition, RequisitionStatus::Cancelled, 'requisition.cancelled', ['note' => $reason]);

            $requisition->methodChanges()->where('status', MethodChangeStatus::Proposed)->lockForUpdate()->get()
                ->each(function (ProcurementMethodChange $change) use ($actor): void {
                    $this->cancelApproval->execute($actor, $change);
                    $change->forceFill(['status' => MethodChangeStatus::Cancelled, 'decided_at' => now()])->save();
                });

            if ($wasApproved) {
                $this->budget->release($requisition, (string) $reason);
            }

            return $requisition;
        });
    }
}
