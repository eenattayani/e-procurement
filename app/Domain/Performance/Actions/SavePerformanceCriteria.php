<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Performance\Enums\CriterionSource;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Support\Money\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Seluruh kriteria disimpan sekaligus agar bobot aktifnya selalu 100%. Penilaian yang sudah dibuat memakai salinannya. */
class SavePerformanceCriteria extends PerformanceAction
{
    /** @param list<array<string, mixed>> $criteria Yang tidak dikirim menjadi nonaktif */
    public function execute(User $actor, array $criteria): void
    {
        $this->authorize($actor, 'update', PerformanceCriterion::class);

        /** @var list<array{id?: int|string|null, name: string, weight: string, source: string}> $rows */
        $rows = array_values(Validator::make(['criteria' => $criteria], [
            'criteria' => ['required', 'array', 'between:1,20'],
            'criteria.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('performance_criteria', 'id')],
            'criteria.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'criteria.*.weight' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            'criteria.*.source' => ['required', Rule::enum(CriterionSource::class)],
        ], attributes: [
            'criteria' => __('Kriteria'), 'criteria.*.name' => __('Nama kriteria'), 'criteria.*.weight' => __('Bobot'), 'criteria.*.source' => __('Asal nilai'),
        ])->validate()['criteria']);

        $total = array_reduce($rows, fn (string $sum, array $row): string => Quantity::add($sum, (string) $row['weight']), '0');

        if (Quantity::compare($total, '100') !== 0) {
            throw ValidationException::withMessages(['criteria' => __('Jumlah bobot harus 100%. Sekarang :total%.', ['total' => Quantity::format($total)])]);
        }

        $this->transact($actor, function () use ($rows): void {
            $existing = PerformanceCriterion::query()->lockForUpdate()->get();
            $kept = [];

            foreach ($rows as $index => $row) {
                $sameName = $existing->first(fn (PerformanceCriterion $other): bool => mb_strtolower($other->name) === mb_strtolower($row['name']));
                $criterion = $existing->find((int) ($row['id'] ?? 0)) ?? $sameName ?? new PerformanceCriterion;

                if ($sameName !== null && ! $sameName->is($criterion) && ! in_array($sameName->id, array_map(intval(...), array_column($rows, 'id')), true)) {
                    throw ValidationException::withMessages(["criteria.{$index}.name" => __('Nama ini dipakai kriteria nonaktif. Pakai nama lain.')]);
                }

                $criterion->fill(['name' => $row['name'], 'weight' => (string) $row['weight'], 'source' => $row['source'], 'is_active' => true, 'sequence' => $index + 1])->save();
                $kept[] = $criterion->id;
            }

            $existing->whereNotIn('id', $kept)->where('is_active', true)->each(fn (PerformanceCriterion $criterion) => $criterion->fill(['is_active' => false])->save());
        });
    }
}
