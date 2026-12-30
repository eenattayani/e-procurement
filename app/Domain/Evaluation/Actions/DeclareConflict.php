<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;

/** Pernyataan wajib sebelum menilai (PRD 2). Dapat diubah menjadi ada konflik, tetapi tidak sebaliknya. */
class DeclareConflict extends SourcingAction
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingPackage $package, array $data): CommitteeMember
    {
        $this->authorize($actor, 'evaluate', $package);
        $validated = Validator::make($data, ['has_conflict' => ['required', 'boolean'], 'note' => ['required_if:has_conflict,true', 'nullable', 'string', 'max:1000']],
            attributes: ['has_conflict' => __('Pernyataan'), 'note' => __('Penjelasan')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): CommitteeMember {
            $package = $this->lock($package, SourcingStatus::Published, SourcingStatus::Closed, SourcingStatus::SubmissionClosed, SourcingStatus::Opened, SourcingStatus::Evaluation);
            $member = $package->members()->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            $hasConflict = (bool) $validated['has_conflict'];

            if ($package->isScoringLocked()) {
                throw new BusinessRuleException(__('Hasil evaluasi sudah dikunci.'));
            }

            if ($member->has_conflict === true && ! $hasConflict) {
                throw new BusinessRuleException(__('Pernyataan konflik tidak dapat dicabut. Hubungi petugas pengadaan.'));
            }

            $member->forceFill(['has_conflict' => $hasConflict, 'conflict_declared_at' => now(), 'conflict_note' => $validated['note'] ?? null])->save();
            Audit::record($hasConflict ? 'sourcing.conflict_reported' : 'sourcing.conflict_cleared', $package, properties: ['note' => $member->conflict_note]);

            return $member;
        });
    }
}
