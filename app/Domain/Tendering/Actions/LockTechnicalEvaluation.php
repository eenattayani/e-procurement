<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Actions\RefreshEvaluationResults;
use App\Domain\Evaluation\EvaluationProgress;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Dua sampul: menutup penilaian administrasi dan teknis. Baru setelah ini sampul harga boleh dibuka, dan hanya untuk yang lulus (M08). */
class LockTechnicalEvaluation extends TenderAction
{
    public function __construct(private readonly EvaluationProgress $progress, private readonly RefreshEvaluationResults $refreshResults, private readonly SourcingNotifier $notifier) {}

    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);

        return $this->transact($actor, function () use ($package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Evaluation);

            if (! $package->isTwoEnvelope()) {
                throw new BusinessRuleException(__('Tender satu sampul dikunci lewat hasil evaluasi.'));
            }

            if ($package->isScoringLocked()) {
                throw new BusinessRuleException(__('Evaluasi teknis sudah dikunci.'));
            }

            $problems = $this->progress->problems($package);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $package->forceFill(['technical_locked_at' => now()])->save();
            EvaluationScore::query()->whereIn('member_id', $package->members()->select('id'))->update(['locked_at' => now()]);
            $this->refreshResults->execute($package);
            $passed = $package->results()->where('technical_passed', true)->distinct()->count('participant_id');
            Audit::record('sourcing.technical_locked', $package, properties: ['note' => __(':count peserta lulus.', ['count' => $passed])]);

            if ($passed > 0) {
                $this->notifier->committee($package, TemplateCode::TenderOpeningRequested, ['tahap' => EnvelopeKind::Price->label()]);
            }

            return $package;
        });
    }
}
