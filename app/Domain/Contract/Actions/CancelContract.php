<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use Illuminate\Support\Facades\Validator;

/** Hanya draft. Kontrak yang sudah berlaku memakai penghentian. */
class CancelContract extends ContractAction
{
    public function execute(User $actor, Contract $contract, ?string $reason): Contract
    {
        $this->authorize($actor, 'manage', $contract);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($contract, $reason): Contract {
            $contract = $this->lock($contract, ContractStatus::Draft);
            $contract->forceFill(['close_reason' => $reason, 'closed_at' => now()]);
            $this->transition($contract, ContractStatus::Cancelled, 'contract.cancelled', ['note' => $reason]);

            return $contract;
        });
    }
}
