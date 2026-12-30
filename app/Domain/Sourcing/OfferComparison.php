<?php

namespace App\Domain\Sourcing;

use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Files\PrivateFile;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Support\Collection;

/**
 * Tabel perbandingan dari sampul yang sudah dibuka (M07).
 *
 * @phpstan-type Offer array{participant_id: int, vendor: string, delivery_days: int|null, valid_until: string|null, note: string|null, files: list<array{name: string, url: string}>, initial_total: Money, total: Money, is_negotiated: bool, is_price_open: bool, result: EvaluationResult|null}
 * @phpstan-type Cell array{unit_price: Money, discount: Money, total: Money, note: string|null, is_lowest: bool}
 * @phpstan-type Row array{description: string, quantity: string, cells: array<int, Cell|null>, results: array<int, EvaluationResult>}
 */
class OfferComparison
{
    public function __construct(private readonly LatestOffers $offers) {}

    /** @return array{offers: list<Offer>, rows: list<Row>} */
    public function build(SourcingPackage $package): array
    {
        $byParticipant = $this->offers->openedBids($package)->groupBy('participant_id');
        $results = $package->results()->get()->toBase();
        $prices = [];
        $offers = [];

        foreach ($byParticipant as $participantId => $bids) {
            /** @var Collection<int, Bid> $bids */
            $first = $bids->firstOrFail();
            $last = $bids->reverse()->firstOrFail();

            foreach ($bids as $bid) {
                foreach ($bid->openedPrices() as $price) {
                    $prices[$price->sourcing_item_id][$participantId] = $price;
                }
            }

            $offers[] = [
                'participant_id' => (int) $participantId, 'vendor' => (string) $first->participant?->vendor?->name,
                'delivery_days' => $last->deliveryDays() ?? $first->deliveryDays(), 'valid_until' => $last->validUntil()?->format('d/m/Y'), 'note' => $last->openedNote(),
                'files' => array_values($bids->flatMap(fn (Bid $bid) => $bid->openedFiles())->map(fn (PrivateFile $file): array => ['name' => $file->original_name, 'url' => $file->url()])->all()),
                'initial_total' => $this->sum($first->openedPrices()), 'total' => Money::zero(), 'is_negotiated' => $bids->count() > 1,
                'is_price_open' => $bids->contains(fn (Bid $bid): bool => $bid->isPriceOpened()),
                'result' => $results->first(fn (EvaluationResult $result): bool => $result->participant_id === $participantId && $result->sourcing_item_id === null),
            ];
        }

        foreach ($offers as $index => $offer) {
            $offers[$index]['total'] = $this->sum(array_filter(array_map(fn (array $row): ?BidItemPrice => $row[$offer['participant_id']] ?? null, $prices)));
        }

        return ['offers' => $offers, 'rows' => array_values($package->items()->with('unit')->get()->toBase()->map(fn (SourcingItem $item): array => [
            'description' => $item->description, 'quantity' => Quantity::format($item->quantity).' '.$item->unit?->name,
            'cells' => $this->cells($prices[$item->id] ?? [], array_column($offers, 'participant_id')),
            'results' => $results->where('sourcing_item_id', $item->id)->keyBy('participant_id')->all(),
        ])->all())];
    }

    /**
     * @param  array<int, BidItemPrice>  $prices
     * @param  list<int>  $participants
     * @return array<int, Cell|null>
     */
    private function cells(array $prices, array $participants): array
    {
        $lowest = array_reduce($prices, fn (?Money $low, BidItemPrice $price): Money => $low === null || Money::of($price->total)->compare($low) < 0 ? Money::of($price->total) : $low);
        $cells = [];

        foreach ($participants as $id) {
            $price = $prices[$id] ?? null;
            $cells[$id] = $price === null ? null : [
                'unit_price' => Money::of($price->unit_price), 'discount' => Money::of($price->discount), 'total' => Money::of($price->total), 'note' => $price->note,
                'is_lowest' => $lowest !== null && $lowest->equals(Money::of($price->total)),
            ];
        }

        return $cells;
    }

    /** @param iterable<BidItemPrice> $prices */
    private function sum(iterable $prices): Money
    {
        $sum = Money::zero();

        foreach ($prices as $price) {
            $sum = $sum->add(Money::of($price->total));
        }

        return $sum;
    }
}
