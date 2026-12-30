<?php

namespace App\Domain\Sourcing;

use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingPackage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Isi terakhir yang sah per peserta, hanya dari sampul yang sudah dibuka (K-25). */
class LatestOffers
{
    /**
     * Penawaran yang minimal satu sampulnya sudah dibuka, putaran terakhir di belakang. Sampul yang masih tersegel tidak dimuat.
     *
     * @return Collection<int, Bid>
     */
    public function openedBids(SourcingPackage $package): Collection
    {
        $opened = fn ($envelopes) => $envelopes->whereNotNull('opened_at');

        return Bid::query()->with(['envelopes' => fn ($envelopes) => $opened($envelopes)->with(['prices', 'files']), 'round', 'participant.vendor'])
            ->where('status', BidStatus::Submitted)
            ->whereHas('round', fn (Builder $round) => $round->where('package_id', $package->id)->whereNotNull('opened_at'))
            ->whereHas('envelopes', $opened)
            ->orderBy('round_id')->orderBy('id')->get()->toBase();
    }

    /** @return array<int, array<int, BidItemPrice>> Berindeks ID peserta lalu ID item paket */
    public function prices(SourcingPackage $package): array
    {
        $prices = [];

        foreach ($this->openedBids($package) as $bid) {
            foreach ($bid->openedPrices() as $price) {
                $prices[$bid->participant_id][$price->sourcing_item_id] = $price;
            }
        }

        return $prices;
    }
}
