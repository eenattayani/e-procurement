<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval setelah tingkat terakhir setuju. Revisi lama digantikan. */
class ActivatePlan extends PlanAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, ProcurementPlan $plan): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($plan)) {
            throw new BusinessRuleException(__('Rencana belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($plan): void {
            $this->ensureUsedItemsRemain($plan);

            ProcurementPlan::query()
                ->where(['fiscal_year' => $plan->fiscal_year, 'division_id' => $plan->division_id, 'status' => PlanStatus::Active])
                ->lockForUpdate()->get()
                ->each(fn (ProcurementPlan $previous) => $this->transition($previous, PlanStatus::Superseded, 'plan.superseded'));

            $plan->forceFill(['activated_at' => now()]);
            $this->transition($plan, PlanStatus::Active, 'plan.activated');
        });
    }
}
