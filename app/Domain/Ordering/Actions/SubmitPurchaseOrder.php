<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Approval\Enums\ApproverType;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Contract\ContractCeiling;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\OrderBudget;
use App\Domain\Ordering\OrderReadiness;
use App\Domain\Requisition\Actions\SyncRequisitionProgress;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\Settings;

class SubmitPurchaseOrder extends OrderAction
{
    public function __construct(
        private readonly OrderReadiness $readiness,
        private readonly OrderBudget $budget,
        private readonly VendorEligibility $eligibility,
        private readonly ContractCeiling $contracts,
        private readonly SyncRequisitionProgress $progress,
        private readonly SubmitForApproval $submit,
        private readonly Settings $settings,
    ) {}

    public function execute(User $actor, PurchaseOrder $order): PurchaseOrder
    {
        $this->authorize($actor, 'update', $order);

        return $this->transact($actor, function () use ($actor, $order): PurchaseOrder {
            $order = $this->lock($order, OrderStatus::Draft);
            $prItems = $this->progress->lockAll($order->allocations()->pluck('pr_item_id'));
            $this->eligibility->ensureEligible($order->vendor()->firstOrFail());
            $this->contracts->ensureAllowed($order);
            $problems = $this->readiness->problems($order);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $shortages = $this->budget->shortages($order, $prItems);

            if ($shortages !== [] && $this->settings->string('budget.overrun_policy') === 'block') {
                throw new BusinessRuleException(implode(' ', $shortages));
            }

            $order->forceFill(['is_over_budget' => $shortages !== []]);
            $this->transition($order, OrderStatus::PendingApproval, 'order.submitted', $shortages === [] ? [] : ['note' => implode(' ', $shortages)]);
            $this->submit->execute($actor, $order, $shortages === [] ? [] : [$this->financeStep()]);

            return $order;
        });
    }

    /** Kelebihan anggaran membutuhkan persetujuan Finance setelah matriks biasa (PRD 4.3). */
    private function financeStep(): ApprovalRuleStep
    {
        return new ApprovalRuleStep([
            'approver_type' => ApproverType::Role,
            'role_id' => Role::query()->where('name', RoleName::Finance->value)->firstOrFail()->id,
        ]);
    }
}
