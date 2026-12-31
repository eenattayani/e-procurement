<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Contract\ContractReadiness;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Exceptions\BusinessRuleException;

class SubmitContract extends ContractAction
{
    public function __construct(
        private readonly ContractReadiness $readiness,
        private readonly VendorEligibility $eligibility,
        private readonly SubmitForApproval $submit,
    ) {}

    public function execute(User $actor, Contract $contract): Contract
    {
        $this->authorize($actor, 'update', $contract);

        return $this->transact($actor, function () use ($actor, $contract): Contract {
            $contract = $this->lock($contract, ContractStatus::Draft);
            $this->eligibility->ensureEligible($contract->vendor()->firstOrFail());
            $problems = $this->readiness->problems($contract);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $this->transition($contract, ContractStatus::PendingApproval, 'contract.submitted');
            $this->submit->execute($actor, $contract);

            return $contract;
        });
    }
}
