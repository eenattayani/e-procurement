<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\TermStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Quantity;

class CompleteContract extends ContractAction
{
    public function execute(User $actor, Contract $contract): Contract
    {
        $this->authorize($actor, 'manage', $contract);

        return $this->transact($actor, function () use ($contract): Contract {
            $contract = $this->lock($contract, ContractStatus::Active, ContractStatus::Expired);
            $problems = $this->problems($contract);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $contract->forceFill(['closed_at' => now()]);
            $this->transition($contract, ContractStatus::Completed, 'contract.completed');

            return $contract;
        });
    }

    /** @return list<string> */
    private function problems(Contract $contract): array
    {
        $open = $contract->orders()->whereNotIn('status', [OrderStatus::Closed, OrderStatus::Cancelled])->orderBy('id')->pluck('number');
        $terms = $contract->terms()->get();
        // Kontrak payung yang diterima per jumlah tidak pernah memakai terminnya.
        $isByTerm = $terms->contains(fn (ContractTerm $term): bool => $term->status === TermStatus::Received);
        $missing = $terms->reject(fn (ContractTerm $term): bool => $term->status === TermStatus::Received);

        return array_values(array_filter([
            $contract->orders()->where('status', OrderStatus::Closed)->doesntExist() ? __('Belum ada PO yang selesai pada kontrak ini.') : null,
            $open->isEmpty() ? null : __('PO belum ditutup: :numbers.', ['numbers' => $open->implode(', ')]),
            $contract->obligations()->whereNull('completed_at')->exists() ? __('Masih ada kewajiban vendor yang belum dipenuhi.') : null,
            $contract->openAmendment() === null ? null : __('Masih ada addendum yang menunggu persetujuan.'),
            $isByTerm && $missing->isNotEmpty() ? __('Termin belum selesai: :terms.', ['terms' => $missing->map(fn (ContractTerm $term): string => $term->name.' ('.Quantity::format($term->percentage).'%)')->implode(', ')]) : null,
        ]));
    }
}
