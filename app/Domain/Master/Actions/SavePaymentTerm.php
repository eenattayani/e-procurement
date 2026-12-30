<?php

namespace App\Domain\Master\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\PaymentTerm;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SavePaymentTerm extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?PaymentTerm $term = null): PaymentTerm
    {
        $this->authorize($actor, $term ? 'update' : 'create', $term ?? PaymentTerm::class);

        $validated = Validator::make($this->normalizeCode($data), [
            'code' => ['required', ...$this->codeRules(30), Rule::unique(PaymentTerm::class, 'code')->ignore($term)],
            'name' => ['required', 'string', 'max:150'],
            'due_days' => ['required', 'integer', 'between:0,365'],
            'is_active' => ['required', 'boolean'],
        ], attributes: ['code' => __('Kode'), 'name' => __('Nama'), 'due_days' => __('Jatuh tempo')])->validate();

        return $this->transact($actor, function () use ($term, $validated): PaymentTerm {
            $term ??= new PaymentTerm;
            $term->fill($validated)->save();

            return $term;
        });
    }
}
