<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;

class RevokeApprovalDelegation extends Action
{
    public function execute(User $actor, ApprovalDelegation $delegation): ApprovalDelegation
    {
        $this->authorize($actor, 'update', $delegation);

        return $this->transact($actor, function () use ($delegation): ApprovalDelegation {
            $delegation = ApprovalDelegation::query()->lockForUpdate()->findOrFail($delegation->id);

            if (! $delegation->isRevocable()) {
                throw new BusinessRuleException(__('Delegasi ini sudah dicabut atau berakhir.'));
            }

            $delegation->forceFill(['revoked_at' => now()])->save();

            return $delegation;
        });
    }
}
