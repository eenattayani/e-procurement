<?php

namespace App\Domain\Sourcing;

use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidEnvelope;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * Membuka satu jenis sampul pada satu putaran. Hanya dipanggil OpenBids (RFQ) dan ConfirmOpening (tender),
 * di dalam transaksi dan setelah syarat pembukaannya diperiksa.
 */
class EnvelopeOpener
{
    public function __construct(private readonly SealedBidReader $reader, private readonly SourcingNotifier $notifier) {}

    /**
     * @param  list<int>|null  $participantIds  Null berarti semua peserta yang penawarannya berlaku
     * @return Collection<int, Bid> Penawaran yang sampulnya dibuka
     */
    public function open(SourcingPackage $package, SourcingRound $round, EnvelopeKind $kind, ?array $participantIds = null): Collection
    {
        $bids = $round->bids()->with('participant.vendor')->where('status', BidStatus::Submitted)->when($participantIds !== null, fn ($query) => $query->whereIn('participant_id', $participantIds))
            ->orderBy('participant_id')->get();
        $items = $package->items()->get()->keyBy('id');

        foreach ($bids as $bid) {
            $this->openEnvelope($bid->envelopes()->with('files')->where('kind', $kind)->first() ?? throw new BusinessRuleException(__('Sampul penawaran tidak ditemukan.')), $items);
        }

        return $bids;
    }

    /** Riwayat pengiriman baru boleh masuk audit setelah pembukaan (K-14). */
    public function recordHistory(SourcingPackage $package, SourcingRound $round): void
    {
        foreach ($round->bids()->with('participant.vendor')->orderBy('participant_id')->orderBy('version')->get() as $bid) {
            Audit::record('sourcing.bid_recorded', $package, properties: ['note' => __(':vendor: versi :version dikirim :time, :status, tanda terima :receipt.', [
                'vendor' => $bid->participant?->vendor?->name, 'version' => $bid->version, 'time' => $this->notifier->time($bid->submitted_at), 'status' => $bid->status->label(), 'receipt' => $bid->receipt_code,
            ])]);
        }
    }

    /** @param Collection<int, SourcingItem> $items */
    private function openEnvelope(BidEnvelope $envelope, Collection $items): void
    {
        if ($envelope->opened_at !== null) {
            throw new BusinessRuleException(__('Sampul ini sudah dibuka.'));
        }

        $envelope->forceFill(['opened_at' => now()])->save();
        $content = $this->reader->opened($envelope);
        $envelope->forceFill(['delivery_days' => $content['delivery_days'], 'valid_until' => $content['valid_until'], 'note' => $content['note']])->save();

        foreach ($content['items'] as $row) {
            $item = $items->get($row['id']) ?? throw new BusinessRuleException(__('Ada item yang bukan bagian dari paket ini.'));
            $total = Money::of($row['unit_price'])->multiply($item->quantity)->subtract(Money::of($row['discount']));
            $envelope->prices()->save((new BidItemPrice)->forceFill([
                'sourcing_item_id' => $item->id, 'quantity' => $item->quantity, 'unit_price' => $row['unit_price'], 'discount' => $row['discount'], 'total' => $total->amount, 'note' => $row['note'],
            ]));
        }

        foreach ($content['files'] as $file) {
            $envelope->files->firstWhere('uuid', $file['uuid'])?->forceFill(['original_name' => $file['name'], 'mime' => $file['mime']])->save();
        }
    }
}
