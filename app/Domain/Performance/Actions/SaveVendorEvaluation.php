<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Performance\Enums\Grade;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Support\Audit\Audit;
use App\Support\Money\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Nilai yang berbeda dari usulan sistem wajib beralasan. Kriteria yang belum dinilai boleh kosong selama draft. */
class SaveVendorEvaluation extends PerformanceAction
{
    public function __construct(private readonly DocumentContributors $contributors) {}

    /** @param array<string, mixed> $data scores berindeks ID baris nilai */
    public function execute(User $actor, VendorEvaluation $evaluation, array $data): VendorEvaluation
    {
        $this->authorize($actor, 'update', $evaluation);

        $validated = Validator::make($data, [
            'recommendation' => ['nullable', 'string', 'max:2000'],
            'scores' => ['required', 'array'],
            'scores.*.score' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'scores.*.note' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['recommendation' => __('Catatan'), 'scores' => __('Nilai'), 'scores.*.score' => __('Nilai'), 'scores.*.note' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($actor, $evaluation, $validated): VendorEvaluation {
            $evaluation = $this->lockDraft($evaluation);
            $rows = $evaluation->scores()->get();
            $old = $new = [];
            $total = '0';

            if (array_diff(array_keys($validated['scores']), $rows->modelKeys()) !== []) {
                throw ValidationException::withMessages(['scores' => __('Kriteria tidak termasuk dalam penilaian ini.')]);
            }

            foreach ($rows as $row) {
                $old[$row->name] = $row->score;
                $input = $validated['scores'][$row->id] ?? ['score' => $row->score, 'note' => $row->note];
                $row->forceFill(['score' => blank($input['score'] ?? null) ? null : (string) $input['score'], 'note' => $input['note'] ?? null]);

                if ($row->score !== null && ! $row->followsSuggestion() && blank($row->note)) {
                    throw ValidationException::withMessages(["scores.{$row->id}.note" => __('Jelaskan alasan nilai :name berbeda dari usulan sistem.', ['name' => $row->name])]);
                }

                $row->save();
                $new[$row->name] = $row->score;
                $total = $total === null || $row->weighted() === null ? null : Quantity::add($total, $row->weighted());
            }

            $evaluation->forceFill([
                'recommendation' => $validated['recommendation'] ?? null, 'assessed_by' => $actor->id,
                'total_score' => $total, 'grade' => $total === null ? null : Grade::fromScore($total),
            ])->save();

            $this->contributors->record($actor, $evaluation);

            if ($old !== $new) {
                Audit::record('evaluation.scored', $evaluation, ['scores' => $old], ['scores' => $new]);
            }

            return $evaluation;
        });
    }
}
