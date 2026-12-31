<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;

abstract class PerformanceAction extends Action
{
    protected function module(): Module
    {
        return Module::VendorPerformance;
    }

    protected function lock(VendorEvaluation $evaluation): VendorEvaluation
    {
        return VendorEvaluation::query()->lockForUpdate()->findOrFail($evaluation->id);
    }

    protected function lockDraft(VendorEvaluation $evaluation): VendorEvaluation
    {
        $evaluation = $this->lock($evaluation);

        if ($evaluation->status !== EvaluationStatus::Draft) {
            throw new BusinessRuleException(__('Penilaian berstatus :status tidak dapat diubah.', ['status' => $evaluation->status->label()]));
        }

        return $evaluation;
    }

    protected function transition(VendorEvaluation $evaluation, EvaluationStatus $to, string $event): void
    {
        $from = $evaluation->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status penilaian tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $evaluation->forceFill(['status' => $to])->save();
        Audit::record($event, $evaluation, ['status' => $from->value], ['status' => $to->value]);
    }
}
