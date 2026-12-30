<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Exceptions\BusinessRuleException;

/** Menarik penawaran sebelum batas waktu. Vendor masih dapat mengirim versi baru. Dicatat di audit saat pembukaan (K-14). */
class WithdrawBid extends SourcingAction
{
    public function execute(VendorUser $actor, SourcingPackage $package): void
    {
        $this->authorize($actor, 'bid', $package);

        $this->transact($actor, function () use ($actor, $package): void {
            $round = $this->lockCurrentRound($this->lock($package, SourcingStatus::Published, SourcingStatus::Evaluation));

            if (! $round->isOpenForBids()) {
                throw new BusinessRuleException(__('Batas waktu sudah lewat, sehingga penawaran tidak dapat ditarik.'));
            }

            $bid = $round->bids()->where('status', BidStatus::Submitted)->whereRelation('participant', 'vendor_id', $actor->vendor_id)->first()
                ?? throw new BusinessRuleException(__('Belum ada penawaran yang dapat ditarik.'));
            $bid->forceFill(['status' => BidStatus::Withdrawn])->save();
        });
    }
}
