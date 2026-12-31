<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\ContractObligation;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;

class CompleteObligation extends ContractAction
{
    public function execute(User $actor, ContractObligation $obligation, ?string $note = null): ContractObligation
    {
        $contract = $obligation->contract()->firstOrFail();
        $this->authorize($actor, 'manage', $contract);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:1000']], attributes: ['note' => __('Catatan')])->validate();

        return $this->transact($actor, function () use ($actor, $contract, $obligation, $note): ContractObligation {
            $contract = $this->lock($contract, ContractStatus::Active, ContractStatus::Expired);
            $obligation = $contract->obligations()->lockForUpdate()->findOrFail($obligation->id);

            if ($obligation->completed_at !== null) {
                throw new BusinessRuleException(__('Kewajiban ini sudah ditandai terpenuhi.'));
            }

            $obligation->forceFill(['completed_at' => now(), 'completed_by' => $actor->id, 'note' => $note])->save();
            Audit::record('contract.obligation_completed', $contract, properties: ['note' => trim("{$obligation->description}. {$note}")]);

            return $obligation;
        });
    }
}
