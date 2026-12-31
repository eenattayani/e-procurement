<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CancelApproval;
use App\Domain\Contract\ContractNotifier;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** PO baru langsung ditolak. PO yang sudah berjalan diselesaikan atau ditutup sendiri, karena barangnya mungkin sudah dikirim. */
class TerminateContract extends ContractAction
{
    public function __construct(private readonly CancelApproval $cancelApproval, private readonly ContractNotifier $notifier) {}

    public function execute(User $actor, Contract $contract, ?string $reason): Contract
    {
        $this->authorize($actor, 'terminate', $contract);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan penghentian')])->validate();

        return $this->transact($actor, function () use ($actor, $contract, $reason): Contract {
            $contract = $this->lock($contract, ContractStatus::Active, ContractStatus::Expired);
            $amendment = $contract->openAmendment();

            if ($amendment !== null) {
                $this->cancelApproval->execute($actor, $amendment);
                $amendment->forceFill(['status' => AmendmentStatus::Cancelled, 'decided_at' => now()])->save();
            }

            $contract->forceFill(['close_reason' => $reason, 'closed_at' => now()]);
            $this->transition($contract, ContractStatus::Terminated, 'contract.terminated', ['note' => $reason]);
            $this->notifier->vendor($contract, TemplateCode::ContractTerminated, ['alasan' => (string) $reason]);

            return $contract;
        });
    }
}
