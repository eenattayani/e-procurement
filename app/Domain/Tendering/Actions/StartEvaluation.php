<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;

/** Memulai penilaian setelah pembukaan dan berita acaranya selesai. */
class StartEvaluation extends TenderAction
{
    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'conduct', $package);

        return $this->transact($actor, function () use ($package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Opened);
            $this->transition($package, SourcingStatus::Evaluation, 'sourcing.evaluation_started');

            return $package;
        });
    }
}
