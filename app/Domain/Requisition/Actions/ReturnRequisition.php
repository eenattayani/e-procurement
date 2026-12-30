<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval saat PR ditolak atau diminta revisi. Anggaran belum terbebani pada tahap ini. */
class ReturnRequisition extends RequisitionAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, PurchaseRequisition $requisition): void
    {
        [$status, $event] = match ($request->status) {
            ApprovalStatus::Rejected => [RequisitionStatus::Rejected, 'requisition.rejected'],
            ApprovalStatus::Revision => [RequisitionStatus::Revision, 'requisition.revision_requested'],
            default => throw new BusinessRuleException(__('PR belum diputuskan.')),
        };

        if (! $request->approvable()->is($requisition)) {
            throw new BusinessRuleException(__('PR belum diputuskan.'));
        }

        $this->transact($this->context->actor(), fn () => $this->transition($requisition, $status, $event));
    }
}
