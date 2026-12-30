<?php

namespace App\Domain\Master\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Holiday;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveHoliday extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?Holiday $holiday = null): Holiday
    {
        $this->authorize($actor, $holiday ? 'update' : 'create', $holiday ?? Holiday::class);

        $validated = Validator::make($data, [
            'date' => ['required', 'date_format:Y-m-d', Rule::unique(Holiday::class, 'date')->ignore($holiday)],
            'name' => ['required', 'string', 'max:150'],
        ], attributes: ['date' => __('Tanggal'), 'name' => __('Keterangan')])->validate();

        return $this->transact($actor, function () use ($holiday, $validated): Holiday {
            $holiday ??= new Holiday;
            $holiday->fill($validated)->save();

            return $holiday;
        });
    }
}
