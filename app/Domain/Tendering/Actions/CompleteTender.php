<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingAllocation;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Tendering\Models\TenderDetail;
use App\Support\Exceptions\BusinessRuleException;

/** Menutup tender setelah masa sanggah habis dan semua sanggahan terjawab. Baru setelah ini PO boleh dibuat. */
class CompleteTender extends TenderAction
{
    public function __construct(private readonly SourcingAllocation $allocation) {}

    /** @param User|null $actor Null berarti dijalankan jadwal */
    public function execute(?User $actor, SourcingPackage $package): SourcingPackage
    {
        if ($actor !== null) {
            $this->authorize($actor, 'manage', $package);
        }

        return $this->transact($actor, function () use ($package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Awarded, SourcingStatus::Objection);
            /** @var TenderDetail $detail */
            $detail = $package->tender()->firstOrFail();

            if ($package->status === SourcingStatus::Awarded && ($detail->announced_at === null || $detail->objection_ends_at !== null)) {
                throw new BusinessRuleException(__('Umumkan pemenang lebih dulu.'));
            }

            if ($detail->acceptsObjections()) {
                throw new BusinessRuleException(__('Masa sanggah belum berakhir.'));
            }

            if ($package->objections()->where('status', ObjectionStatus::Submitted)->exists()) {
                throw new BusinessRuleException(__('Masih ada sanggahan yang belum dijawab.'));
            }

            $detail->forceFill(['completed_at' => now()])->save();
            $this->transition($package, SourcingStatus::Completed, 'sourcing.completed');
            $this->allocation->releaseUnawarded($package, array_values(array_map(intval(...), $package->awards()->where('status', AwardStatus::Approved)->pluck('id')->all())));

            return $package;
        });
    }
}
