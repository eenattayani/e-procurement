<?php

namespace App\Domain\Master\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\Tax;
use App\Support\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveTax extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?Tax $tax = null): Tax
    {
        $this->authorize($actor, $tax ? 'update' : 'create', $tax ?? Tax::class);

        $validated = Validator::make($this->normalizeCode($data), [
            'code' => ['required', ...$this->codeRules(30)],
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::enum(TaxKind::class)],
            'rate' => ['required', 'numeric', 'decimal:0,4', 'between:0,100'],
            'base_numerator' => ['required', 'integer', 'between:1,1000000'],
            'base_denominator' => ['required', 'integer', 'between:1,1000000'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'is_active' => ['required', 'boolean'],
        ], attributes: [
            'code' => __('Kode'), 'name' => __('Nama'), 'kind' => __('Jenis'), 'rate' => __('Tarif'),
            'base_numerator' => __('Pembilang faktor DPP'), 'base_denominator' => __('Penyebut faktor DPP'),
            'valid_from' => __('Berlaku dari'), 'valid_until' => __('Berlaku sampai'),
        ])->validate();

        return $this->transact($actor, function () use ($tax, $validated): Tax {
            $tax = $tax === null ? new Tax : Tax::query()->lockForUpdate()->findOrFail($tax->id);

            $overlaps = Tax::query()
                ->where('code', $validated['code'])
                ->when($tax->exists, fn (Builder $query) => $query->whereKeyNot($tax->id))
                ->where(fn (Builder $query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $validated['valid_from']))
                ->when($validated['valid_until'] ?? null, fn (Builder $query, string $until) => $query->where('valid_from', '<=', $until))
                ->lockForUpdate()
                ->get();

            if ($overlaps->isNotEmpty()) {
                throw ValidationException::withMessages(['valid_from' => __('Masa berlaku bertumpuk dengan tarif lain berkode sama. Isi tanggal akhir tarif lama lebih dulu.')]);
            }

            $tax->fill(['valid_until' => null, ...$validated])->save();

            return $tax;
        });
    }
}
