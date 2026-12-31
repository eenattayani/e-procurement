<?php

namespace App\Domain\Approval;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Support\Exceptions\BusinessRuleException;

/** Pemisahan wewenang antar dokumen (PRD 2 butir 2 dan 3). Butir 1 dijaga mesin approval lewat `excluded_user_ids`. */
class SegregationOfDuties
{
    /** @return string|null Alasan pengguna ini tidak boleh mencatat penerimaan PO tersebut */
    public function receivingProblem(User $user, PurchaseOrder $order): ?string
    {
        if ($order->created_by === $user->id || $order->approvalRequests()->where('submitted_by', $user->id)->exists()) {
            return __('Pembuat PO tidak boleh mencatat penerimaan PO tersebut.');
        }

        return null;
    }

    public function ensureMayReceive(User $user, PurchaseOrder $order): void
    {
        $problem = $this->receivingProblem($user, $order);

        if ($problem !== null) {
            throw new BusinessRuleException($problem);
        }
    }
}
