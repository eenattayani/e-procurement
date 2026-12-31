<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval saat penilaian ditolak atau diminta revisi. Alasannya ada di riwayat approval. */
class ReturnVendorEvaluation extends PerformanceAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, VendorEvaluation $evaluation): void
    {
        if (! in_array($request->status, [ApprovalStatus::Rejected, ApprovalStatus::Revision], true) || ! $request->approvable()->is($evaluation)) {
            throw new BusinessRuleException(__('Penilaian belum diputuskan.'));
        }

        $this->transact($this->context->actor(), fn () => $this->transition($evaluation, EvaluationStatus::Draft, 'evaluation.returned'));
    }
}
