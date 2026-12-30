<?php

namespace App\Domain\Sourcing;

use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingPackage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Harga terakhir yang sah per peserta, dari sampul yang sudah dibuka (K-25). */
class LatestOffers
{
    /**
     * Penawaran yang sudah dibuka, putaran terakhir di belakang.
     *
     * @return Collection<int, Bid>
     */
    public function openedBids(SourcingPackage $package): Collection
    {
        return Bid::query()->with(['envelope.prices', 'round', 'participant.vendor', 'files'])
            ->where('status', BidStatus::Submitted)
            ->whereHas('round', fn (Builder $round) => $round->where('package_id', $package->id)->whereNotNull('opened_at'))
            ->whereHas('envelope', fn (Builder $envelope) => $envelope->whereNotNull('opened_at'))
            ->orderBy('round_id')->orderBy('id')->get()->toBase();
    }

    /** @return array<int, array<int, BidItemPrice>> Berindeks ID peserta lalu ID item paket */
    public function prices(SourcingPackage $package): array
    {
        $prices = [];

        foreach ($this->openedBids($package) as $bid) {
            foreach ($bid->envelope->prices ?? [] as $price) {
                $prices[$bid->participant_id][$price->sourcing_item_id] = $price;
            }
        }

        return $prices;
    }
}
