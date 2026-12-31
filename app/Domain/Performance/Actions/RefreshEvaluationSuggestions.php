<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Performance\PerformanceMetrics;
use App\Support\Audit\Audit;
use App\Support\Money\Money;

/** Dipakai saat penerimaan periode itu baru dicatat atau diretur setelah draft dibuat. Nilai yang sudah diubah penilai tidak ditimpa. */
class RefreshEvaluationSuggestions extends PerformanceAction
{
    public function __construct(private readonly PerformanceMetrics $metrics, private readonly SaveVendorEvaluation $save) {}

    public function execute(User $actor, VendorEvaluation $evaluation): VendorEvaluation
    {
        $this->authorize($actor, 'update', $evaluation);

        return $this->transact($actor, function () use ($actor, $evaluation): VendorEvaluation {
            $evaluation = $this->lockDraft($evaluation);
            $period = EvaluationPeriod::parse($evaluation->period);
            $vendor = $evaluation->vendor()->firstOrFail();
            $scores = [];

            foreach ($evaluation->scores()->get() as $row) {
                $suggestion = $this->metrics->suggest($row->source, $vendor, $period);
                $followed = $row->suggested_score !== null && $row->followsSuggestion();
                $row->forceFill([
                    'suggested_score' => $suggestion['score'], 'suggestion_basis' => $suggestion['basis'],
                    'score' => $followed || $row->score === null ? $suggestion['score'] : $row->score,
                ]);
                // Nilai manual yang dulu tidak punya pembanding diberi keterangan agar tetap memenuhi aturan alasan.
                $scores[$row->id] = ['score' => $row->score, 'note' => $row->note ?? ($row->followsSuggestion() ? null : __('Dinilai sebelum usulan sistem tersedia.'))];
                $row->save();
            }

            Audit::record('evaluation.refreshed', $evaluation);

            return $this->save->execute($actor, $evaluation, ['recommendation' => $evaluation->recommendation, 'scores' => array_map(
                fn (array $row): array => ['score' => $row['score'] === null ? null : Money::of($row['score'])->amount, 'note' => $row['note']], $scores,
            )]);
        });
    }
}
