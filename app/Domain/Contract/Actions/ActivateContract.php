<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Contract\ContractNotifier;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Dijalankan mesin approval setelah tingkat terakhir setuju. */
class ActivateContract extends ContractAction
{
    public function __construct(private readonly AuditContext $context, private readonly VendorEligibility $eligibility, private readonly ContractNotifier $notifier) {}

    public function execute(ApprovalRequest $request, Contract $contract): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($contract)) {
            throw new BusinessRuleException(__('Kontrak belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($contract): void {
            $this->eligibility->ensureEligible($contract->vendor()->firstOrFail());

            if ($contract->isPastEnd()) {
                throw new BusinessRuleException(__('Masa berlaku kontrak sudah lewat. Kembalikan untuk direvisi.'));
            }

            $contract->forceFill(['activated_at' => now()]);
            $this->transition($contract, ContractStatus::Active, 'contract.activated');
            $this->notifier->vendor($contract, TemplateCode::ContractActivated);
        });
    }
}
