<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\EvaluationProgress;
use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Menyimpan nilai satu evaluator untuk satu peserta. Semua kriteria diisi sekaligus. */
class SaveScores extends SourcingAction
{
    public function __construct(private readonly EvaluationProgress $progress) {}

    /** @param array<array-key, mixed> $scores ID kriteria dan isian `passed` atau `score`, serta `note` */
    public function execute(User $actor, SourcingPackage $package, int $participantId, array $scores): void
    {
        $this->authorize($actor, 'evaluate', $package);
        $validated = Validator::make(['scores' => $scores], [
            'scores.*.passed' => ['nullable', 'boolean'], 'scores.*.score' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'], 'scores.*.note' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['scores.*.score' => __('Nilai'), 'scores.*.note' => __('Catatan'), 'scores.*.passed' => __('Hasil')])->validate()['scores'] ?? [];

        $this->transact($actor, function () use ($actor, $package, $participantId, $validated): void {
            $package = $this->lock($package, SourcingStatus::Evaluation);
            $member = $package->members()->where('user_id', $actor->id)->firstOrFail();

            if (! $member->isCleared()) {
                throw new BusinessRuleException(__('Isi pernyataan bebas konflik kepentingan lebih dulu.'));
            }

            if ($package->evaluation_locked_at !== null) {
                throw new BusinessRuleException(__('Hasil evaluasi sudah dikunci.'));
            }

            if (! in_array($participantId, $this->progress->participantIds($package), true)) {
                throw new BusinessRuleException(__('Peserta ini tidak memiliki penawaran yang dibuka.'));
            }

            $errors = [];

            foreach ($package->criteria()->get() as $criterion) {
                $row = $validated[$criterion->id] ?? [];
                $field = $criterion->stage === CriterionStage::Administrative ? 'passed' : 'score';

                if (blank($row[$field] ?? null)) {
                    $errors["scores.{$criterion->id}.{$field}"] = __('Isi hasil untuk ":name".', ['name' => $criterion->name]);

                    continue;
                }

                if ($field === 'passed' && ! $row['passed'] && blank($row['note'] ?? null)) {
                    $errors["scores.{$criterion->id}.note"] = __('Tulis alasan peserta gugur.');

                    continue;
                }

                $score = $member->scores()->firstOrNew(['criterion_id' => $criterion->id, 'participant_id' => $participantId]);
                $score->fill([$field => $row[$field], 'note' => $row['note'] ?? null])->save();
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        });
    }
}
