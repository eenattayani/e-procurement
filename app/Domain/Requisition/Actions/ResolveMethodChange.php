<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Requisition\Enums\MethodChangeStatus;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\ProcurementMethodChange;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval setelah usulan metode diputuskan. */
class ResolveMethodChange extends RequisitionAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, ProcurementMethodChange $change): void
    {
        if (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true) || ! $request->approvable()->is($change)) {
            throw new BusinessRuleException(__('Usulan metode belum diputuskan.'));
        }

        $this->transact($this->context->actor(), function () use ($request, $change): void {
            $requisition = $this->lock($change->requisition);
            $isApproved = $request->status === ApprovalStatus::Approved;

            if ($requisition->status !== RequisitionStatus::Approved) {
                throw new BusinessRuleException(__('Pengadaan PR ini sudah berjalan, sehingga metodenya tidak dapat diganti.'));
            }

            $change->forceFill(['status' => $isApproved ? MethodChangeStatus::Approved : MethodChangeStatus::Rejected, 'decided_at' => now()])->save();

            if ($isApproved) {
                $requisition->forceFill(['method' => $change->to_method, 'method_override_reason' => $change->reason])->save();
            }

            Audit::record($isApproved ? 'requisition.method_changed' : 'requisition.method_change_rejected', $requisition, ['method' => $change->from_method->value], ['method' => $requisition->method?->value]);
        });
    }
}
