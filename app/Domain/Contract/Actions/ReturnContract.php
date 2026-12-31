<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval saat kontrak ditolak atau diminta revisi. Kontrak kembali ke draft (K-08). */
class ReturnContract extends ContractAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, Contract $contract): void
    {
        if (! in_array($request->status, [ApprovalStatus::Rejected, ApprovalStatus::Revision], true) || ! $request->approvable()->is($contract)) {
            throw new BusinessRuleException(__('Kontrak belum diputuskan.'));
        }

        $this->transact($this->context->actor(), fn () => $this->transition($contract, ContractStatus::Draft, 'contract.returned'));
    }
}
