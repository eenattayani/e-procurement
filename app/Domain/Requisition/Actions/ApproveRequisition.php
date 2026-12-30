<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\RequisitionBudget;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval setelah tingkat terakhir setuju. Bila anggaran tidak cukup, persetujuannya ikut batal. */
class ApproveRequisition extends RequisitionAction
{
    public function __construct(private readonly RequisitionBudget $budget, private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, PurchaseRequisition $requisition): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($requisition)) {
            throw new BusinessRuleException(__('PR belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($requisition): void {
            $requisition->forceFill(['approved_at' => now()]);
            $this->transition($requisition, RequisitionStatus::Approved, 'requisition.approved');
            $this->budget->reserve($requisition);
        });
    }
}
