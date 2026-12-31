<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;

/** Urutan kunci: kontrak, lalu PO. */
abstract class ContractAction extends Action
{
    protected function module(): ?Module
    {
        return Module::Contract;
    }

    protected function lock(Contract $contract, ContractStatus ...$allowed): Contract
    {
        $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);

        if ($allowed !== [] && ! in_array($contract->status, $allowed, true)) {
            throw new BusinessRuleException(__('Aksi ini tidak tersedia untuk kontrak berstatus :status.', ['status' => $contract->status->label()]));
        }

        return $contract;
    }

    /** @param array<string, mixed> $properties */
    protected function transition(Contract $contract, ContractStatus $to, string $event, array $properties = []): void
    {
        $from = $contract->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status kontrak tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $contract->forceFill(['status' => $to])->save();
        Audit::record($event, $contract, ['status' => $from->value], ['status' => $to->value], $properties);
    }
}
