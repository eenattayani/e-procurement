<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval saat rencana ditolak atau diminta revisi. Alasannya ada di riwayat approval. */
class ReturnPlanToDraft extends PlanAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, ProcurementPlan $plan): void
    {
        if (! in_array($request->status, [ApprovalStatus::Rejected, ApprovalStatus::Revision], true) || ! $request->approvable()->is($plan)) {
            throw new BusinessRuleException(__('Rencana belum diputuskan.'));
        }

        $this->transact($this->context->actor(), fn () => $this->transition($plan, PlanStatus::Draft, 'plan.returned'));
    }
}
