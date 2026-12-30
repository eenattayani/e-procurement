<?php

namespace App\Domain\Approval\Enums;

enum ApprovalDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case Revise = 'revise';

    public function stepStatus(): ApprovalStepStatus
    {
        return match ($this) {
            self::Approve => ApprovalStepStatus::Approved,
            self::Reject => ApprovalStepStatus::Rejected,
            self::Revise => ApprovalStepStatus::Revision,
        };
    }

    public function event(): string
    {
        return match ($this) {
            self::Approve => 'approval.approved',
            self::Reject => 'approval.rejected',
            self::Revise => 'approval.revision_requested',
        };
    }
}
