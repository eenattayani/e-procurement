<?php

namespace App\Domain\Tendering;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;

/** Tender yang akan terhenti bila modulnya dimatikan. */
class RunningTenders
{
    /** @return list<string> */
    public function numbers(): array
    {
        return array_values(SourcingPackage::query()->where('type', SourcingType::Tender)
            ->whereNotIn('status', [SourcingStatus::Draft, SourcingStatus::Completed, SourcingStatus::Failed, SourcingStatus::Cancelled])
            ->orderBy('id')->pluck('number')->map(strval(...))->all());
    }
}
