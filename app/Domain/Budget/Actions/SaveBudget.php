<?php

namespace App\Domain\Budget\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Membuat pos anggaran atau mengubah keterangannya. Nominal selalu lewat AllocateBudget. */
class SaveBudget extends Action
{
    public function __construct(private readonly AllocateBudget $allocate) {}

    /** @param array<string, mixed> $data Kunci `allocated` dan `reason` hanya dipakai saat membuat. */
    public function execute(User $actor, array $data, ?Budget $budget = null): Budget
    {
        $this->authorize($actor, $budget ? 'update' : 'create', $budget ?? Budget::class);

        $validated = Validator::make($this->normalizeCode($data), [
            'fiscal_year' => ['required', 'integer', 'between:2000,2100'],
            'division_id' => ['required', 'integer', Rule::exists('divisions', 'id')],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'code' => ['required', ...$this->codeRules(50), Rule::unique(Budget::class, 'code')->where('fiscal_year', $data['fiscal_year'] ?? null)->ignore($budget)],
            'name' => ['required', 'string', 'max:150'],
            'funding_source' => ['required', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'allocated' => $budget === null ? ['required', 'numeric', 'decimal:0,2', 'between:0,9999999999999999'] : ['exclude'],
            'reason' => $budget === null ? ['nullable', 'string', 'max:500'] : ['exclude'],
        ], attributes: [
            'fiscal_year' => __('Tahun anggaran'), 'division_id' => __('Divisi'), 'category_id' => __('Kategori'), 'code' => __('Kode'),
            'name' => __('Nama'), 'funding_source' => __('Sumber anggaran'), 'allocated' => __('Alokasi'), 'reason' => __('Keterangan'),
        ])->validate();

        return $this->transact($actor, function () use ($actor, $budget, $validated): Budget {
            $isNew = $budget === null;
            $budget = $isNew ? new Budget : Budget::query()->lockForUpdate()->findOrFail($budget->id);
            $budget->fill(['category_id' => null, ...collect($validated)->except(['allocated', 'reason'])->all()]);

            // Mutasi yang sudah ada merujuk tahun, divisi, dan kategori saat dibukukan.
            if (! $isNew && $budget->isDirty(['fiscal_year', 'division_id', 'category_id']) && ! $budget->used()->equals(Money::zero())) {
                throw new BusinessRuleException(__('Tahun, divisi, dan kategori tidak dapat diubah karena anggaran sudah terpakai.'));
            }

            $budget->save();

            if ($isNew) {
                $this->allocate->execute($actor, $budget, $validated['allocated'], $validated['reason'] ?? __('Alokasi awal'));
            }

            return $budget->refresh();
        });
    }
}
