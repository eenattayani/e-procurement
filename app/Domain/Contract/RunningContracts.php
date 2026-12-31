<?php

namespace App\Domain\Contract;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;

/** Kontrak yang akan terhenti bila modulnya dimatikan. */
class RunningContracts
{
    /** @return list<string> */
    public function numbers(): array
    {
        return array_values(Contract::query()->whereIn('status', [ContractStatus::PendingApproval, ContractStatus::Active])->orderBy('id')->pluck('number')->map(strval(...))->all());
    }
}
