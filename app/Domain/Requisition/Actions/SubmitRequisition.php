<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Approval\Enums\ApproverType;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Master\Models\Tax;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Requisition\ProcurementMethodSelector;
use App\Domain\Requisition\RequisitionBudget;
use App\Domain\Requisition\RequisitionReadiness;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Money;
use App\Support\Settings\Settings;

/** Memeriksa kelengkapan dan anggaran, menentukan metode, lalu mengirim PR ke mesin approval. */
class SubmitRequisition extends RequisitionAction
{
    public function __construct(
        private readonly RequisitionReadiness $readiness,
        private readonly RequisitionBudget $budget,
        private readonly ProcurementMethodSelector $methods,
        private readonly SubmitForApproval $submit,
        private readonly Settings $settings,
        private readonly Modules $modules,
    ) {}

    public function execute(User $actor, PurchaseRequisition $requisition): PurchaseRequisition
    {
        $this->authorize($actor, 'update', $requisition);

        return $this->transact($actor, function () use ($actor, $requisition): PurchaseRequisition {
            $requisition = $this->lockEditable($requisition);
            $this->followCurrentPlan($requisition);

            $problems = [...$this->readiness->problems($requisition), ...$this->taxProblems($requisition)];

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $shortages = $this->budget->shortages($requisition);

            if ($shortages !== [] && $this->settings->string('budget.overrun_policy') === 'block') {
                throw new BusinessRuleException(implode(' ', $shortages));
            }

            $requisition->forceFill([
                'is_over_budget' => $shortages !== [],
                'method' => $this->methods->for(Money::of($requisition->estimated_total)),
                'submitted_at' => now(),
            ]);
            $this->transition($requisition, RequisitionStatus::Submitted, 'requisition.submitted', $shortages === [] ? [] : ['note' => implode(' ', $shortages)]);
            $this->submit->execute($actor, $requisition, $shortages === [] ? [] : [$this->financeStep()]);

            return $requisition;
        });
    }

    private function followCurrentPlan(PurchaseRequisition $requisition): void
    {
        if (! $this->modules->isEnabled(Module::Planning)) {
            return;
        }

        $requisition->items()->with('planItem.plan')->whereNotNull('plan_item_id')->get()->each(function (PurchaseRequisitionItem $item): void {
            $current = $this->readiness->currentPlanItem($item);

            if ($current !== null && $current->id !== $item->plan_item_id) {
                $item->forceFill(['plan_item_id' => $current->id])->save();
            }
        });
    }

    /** @return list<string> Salinan tarif di draft lama bisa sudah tidak berlaku. */
    private function taxProblems(PurchaseRequisition $requisition): array
    {
        if ($requisition->tax_id === null) {
            return [];
        }

        $tax = Tax::query()->validOn(now($this->settings->timezone())->toDateString())->find($requisition->tax_id);
        $isSame = $tax !== null && $tax->rate === $requisition->tax_rate
            && $tax->base_numerator === $requisition->tax_base_numerator && $tax->base_denominator === $requisition->tax_base_denominator;

        return $isSame ? [] : [__('Tarif pajak sudah berubah. Buka dan simpan ulang PR ini lebih dulu.')];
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
