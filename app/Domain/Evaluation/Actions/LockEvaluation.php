<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\EvaluationProgress;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

/** Menutup penilaian dan menghitung peringkat. Nilai tidak dapat diubah lagi. */
class LockEvaluation extends SourcingAction
{
    public function __construct(private readonly EvaluationProgress $progress, private readonly RefreshEvaluationResults $refreshResults) {}

    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);

        return $this->transact($actor, function () use ($package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Evaluation);

            if ($package->evaluation_locked_at !== null) {
                throw new BusinessRuleException(__('Hasil evaluasi sudah dikunci.'));
            }

            if ($package->isTwoEnvelope()) {
                throw new BusinessRuleException(__('Tender dua sampul dikunci lewat evaluasi teknis. Hasil akhirnya terkunci saat sampul harga dibuka.'));
            }

            $problems = $this->progress->problems($package);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $package->forceFill(['evaluation_locked_at' => now()])->save();
            EvaluationScore::query()->whereIn('member_id', $package->members()->select('id'))->update(['locked_at' => now()]);
            $this->refreshResults->execute($package);
            Audit::record('sourcing.evaluation_locked', $package);

            return $package;
        });
    }
}
