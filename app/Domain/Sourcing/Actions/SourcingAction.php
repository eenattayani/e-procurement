<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

/** Urutan kunci: paket, putaran, PR dan itemnya, lalu anggaran. */
abstract class SourcingAction extends Action
{
    protected function lock(SourcingPackage $package, SourcingStatus ...$allowed): SourcingPackage
    {
        $package = SourcingPackage::query()->lockForUpdate()->findOrFail($package->id);

        if ($allowed !== [] && ! in_array($package->status, $allowed, true)) {
            throw new BusinessRuleException(__('Aksi ini tidak tersedia untuk paket berstatus :status.', ['status' => $package->status->label()]));
        }

        return $package;
    }

    protected function lockCurrentRound(SourcingPackage $package): SourcingRound
    {
        return $package->rounds()->reorder('sequence', 'desc')->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $properties */
    protected function transition(SourcingPackage $package, SourcingStatus $to, string $event, array $properties = []): void
    {
        $from = $package->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status paket tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $package->forceFill(['status' => $to])->save();
        Audit::record($event, $package, ['status' => $from->value], ['status' => $to->value], $properties);
    }
}
