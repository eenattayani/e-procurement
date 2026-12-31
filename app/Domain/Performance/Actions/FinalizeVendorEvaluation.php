<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval setelah tingkat terakhir setuju. */
class FinalizeVendorEvaluation extends PerformanceAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, VendorEvaluation $evaluation): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($evaluation)) {
            throw new BusinessRuleException(__('Penilaian belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($evaluation): void {
            $evaluation->forceFill(['finalized_at' => now()]);
            $this->transition($evaluation, EvaluationStatus::Final, 'evaluation.finalized');
        });
    }
}
