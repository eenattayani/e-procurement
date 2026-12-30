<?php

namespace App\Domain\Master\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Unit;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveUnit extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?Unit $unit = null): Unit
    {
        $this->authorize($actor, $unit ? 'update' : 'create', $unit ?? Unit::class);

        $validated = Validator::make($this->normalizeCode($data), [
            'code' => ['required', ...$this->codeRules(20), Rule::unique(Unit::class, 'code')->ignore($unit)],
            'name' => ['required', 'string', 'max:100'],
            'decimal_places' => ['required', 'integer', 'between:0,4'],
            'is_active' => ['required', 'boolean'],
        ], attributes: ['code' => __('Kode'), 'name' => __('Nama'), 'decimal_places' => __('Angka desimal')])->validate();

        return $this->transact($actor, function () use ($unit, $validated): Unit {
            $unit = $unit === null ? new Unit : Unit::query()->lockForUpdate()->findOrFail($unit->id);

            if ($unit->exists && ! $validated['is_active'] && $unit->items()->where('is_active', true)->exists()) {
                throw new BusinessRuleException(__('Satuan masih dipakai barang/jasa aktif.'));
            }

            $unit->fill($validated)->save();

            return $unit;
        });
    }
}
