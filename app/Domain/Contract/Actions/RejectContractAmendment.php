<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Models\ContractAmendment;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval. Kontrak tidak berubah, dan addendum baru dapat diajukan. */
class RejectContractAmendment extends ContractAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, ContractAmendment $amendment): void
    {
        if (! in_array($request->status, [ApprovalStatus::Rejected, ApprovalStatus::Revision], true) || ! $request->approvable()->is($amendment)) {
            throw new BusinessRuleException(__('Addendum belum diputuskan.'));
        }

        $this->transact($this->context->actor(), function () use ($amendment): void {
            $amendment->forceFill(['status' => AmendmentStatus::Rejected, 'decided_at' => now()])->save();
            Audit::record('contract.amendment_rejected', $amendment->contract()->firstOrFail(), properties: ['note' => __('Addendum :number', ['number' => $amendment->number])]);
        });
    }
}
