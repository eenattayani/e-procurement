<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval saat usulan pemenang ditolak atau diminta revisi. Paket kembali ke evaluasi (K-08). */
class ReturnAward extends SourcingAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, SourcingPackage $package): void
    {
        if (! in_array($request->status, [ApprovalStatus::Rejected, ApprovalStatus::Revision], true) || ! $request->approvable()->is($package)) {
            throw new BusinessRuleException(__('Pemenang belum diputuskan.'));
        }

        $this->transact($this->context->actor(), function () use ($package): void {
            $package->awards()->where('status', AwardStatus::Proposed)->update(['status' => AwardStatus::Rejected, 'decided_at' => now()]);
            $this->transition($package, SourcingStatus::Evaluation, 'sourcing.award_returned');
        });
    }
}
