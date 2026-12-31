<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Enums\Grade;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Support\Exceptions\BusinessRuleException;

class SubmitVendorEvaluation extends PerformanceAction
{
    public function __construct(private readonly SubmitForApproval $submit) {}

    public function execute(User $actor, VendorEvaluation $evaluation): VendorEvaluation
    {
        $this->authorize($actor, 'update', $evaluation);

        return $this->transact($actor, function () use ($actor, $evaluation): VendorEvaluation {
            $evaluation = $this->lock($evaluation);
            $missing = $evaluation->scores()->whereNull('score')->pluck('name');

            if ($missing->isNotEmpty() || $evaluation->total_score === null) {
                throw new BusinessRuleException(__('Lengkapi nilai :criteria sebelum mengajukan.', ['criteria' => $missing->implode(', ') ?: __('semua kriteria')]));
            }

            // Batas grade dapat berubah sejak nilai disimpan.
            $evaluation->forceFill(['grade' => Grade::fromScore($evaluation->total_score), 'submitted_at' => now()]);
            $this->transition($evaluation, EvaluationStatus::Submitted, 'evaluation.submitted');
            $this->submit->execute($actor, $evaluation);

            return $evaluation;
        });
    }
}
