<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveDivision extends Action
{
    /** @param array{code?: mixed, name?: mixed, head_user_id?: mixed, is_active?: mixed} $data */
    public function execute(User $actor, array $data, ?Division $division = null): Division
    {
        $this->authorize($actor, $division ? 'update' : 'create', $division ?? Division::class);

        if (is_string($data['code'] ?? null)) {
            $data['code'] = Str::upper(trim($data['code']));
        }

        $validated = Validator::make($data, [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9\-]+$/', Rule::unique(Division::class, 'code')->ignore($division)],
            'name' => ['required', 'string', 'max:150'],
            'head_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'is_active' => ['required', 'boolean'],
        ], attributes: ['code' => __('Kode'), 'name' => __('Nama'), 'head_user_id' => __('Kepala divisi')])->validate();

        return $this->transact($actor, function () use ($division, $validated): Division {
            $division ??= new Division;

            if ($division->exists && ! $validated['is_active'] && $division->users()->where('is_active', true)->exists()) {
                throw new BusinessRuleException(__('Divisi masih memiliki pengguna aktif. Pindahkan penggunanya lebih dulu.'));
            }

            $division->fill($validated)->save();

            return $division;
        });
    }
}
