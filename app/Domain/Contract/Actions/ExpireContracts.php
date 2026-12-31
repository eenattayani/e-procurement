<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;

/** Dijalankan harian. PO tetap memeriksa tanggalnya sendiri, sehingga jadwal yang terlambat tidak membuka celah. */
class ExpireContracts extends ContractAction
{
    public function execute(): int
    {
        $due = Contract::query()->where('status', ContractStatus::Active)->where('ends_at', '<', Contract::today())->orderBy('id')->get();

        return $due->filter(fn (Contract $contract): bool => $this->transact(null, function () use ($contract): bool {
            $contract = $this->lock($contract);

            if ($contract->status !== ContractStatus::Active || ! $contract->isPastEnd()) {
                return false;
            }

            $this->transition($contract, ContractStatus::Expired, 'contract.expired');

            return true;
        }))->count();
    }
}
