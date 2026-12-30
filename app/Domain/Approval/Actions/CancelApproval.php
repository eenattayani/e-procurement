<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Support\Actions\Action;

/** Dipanggil Action pembatalan milik modul, yang sudah memeriksa izin dan mengunci dokumennya. */
class CancelApproval extends Action
{
    public function execute(?User $actor, Approvable $document): void
    {
        $this->transact($actor, function () use ($document): void {
            $request = $document->approvalRequests()->where('status', ApprovalStatus::Pending)->lockForUpdate()->first();

            if (! $request instanceof ApprovalRequest) {
                return;
            }

            $request->steps()->whereIn('status', [ApprovalStepStatus::Waiting, ApprovalStepStatus::Pending])->update(['status' => ApprovalStepStatus::Skipped]);
            $request->forceFill(['status' => ApprovalStatus::Cancelled, 'decided_at' => now()])->save();
        });
    }
}
