<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Actions\RefreshEvaluationResults;
use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SealedBidReader;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Collection;

/** Membuka semua sampul putaran terakhir setelah batas waktu server lewat. RFQ cukup dibuka satu petugas pengadaan. */
class OpenBids extends SourcingAction
{
    public function __construct(private readonly SealedBidReader $reader, private readonly RefreshEvaluationResults $refreshResults, private readonly SourcingNotifier $notifier) {}

    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);

        return $this->transact($actor, function () use ($actor, $package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Published, SourcingStatus::Closed, SourcingStatus::Evaluation);
            $round = $this->lockCurrentRound($package);

            if ($round->opened_at !== null) {
                throw new BusinessRuleException(__('Penawaran putaran ini sudah dibuka.'));
            }

            if (now()->lt($round->deadline)) {
                throw new BusinessRuleException(__('Penawaran baru dapat dibuka setelah :deadline.', ['deadline' => $this->notifier->time($round->deadline)]));
            }

            if ($package->status === SourcingStatus::Published) {
                $this->transition($package, SourcingStatus::Closed, 'sourcing.closed');
            }

            $bids = $round->bids()->with(['envelope', 'participant.vendor', 'files'])->orderBy('participant_id')->orderBy('version')->get();
            $valid = $bids->where('status', BidStatus::Submitted);

            if ($valid->isEmpty() && $round->type === RoundType::Initial) {
                throw new BusinessRuleException(__('Tidak ada penawaran yang masuk. Nyatakan RFQ ini gagal, lalu buat RFQ ulang bila masih dibutuhkan.'));
            }

            $items = $package->items()->get()->keyBy('id');
            $round->forceFill(['opened_at' => now(), 'opened_by' => $actor->id])->save();

            $valid->each(fn (Bid $bid) => $this->open($bid, $items));
            // Riwayat pengiriman baru boleh masuk audit sekarang (K-14).
            $bids->each(fn (Bid $bid) => Audit::record('sourcing.bid_recorded', $package, properties: ['note' => __(':vendor: versi :version dikirim :time, :status, tanda terima :receipt.', [
                'vendor' => $bid->participant?->vendor?->name, 'version' => $bid->version, 'time' => $this->notifier->time($bid->submitted_at), 'status' => $bid->status->label(), 'receipt' => $bid->receipt_code,
            ])]));

            if ($round->type === RoundType::Initial) {
                $this->transition($package, SourcingStatus::Evaluation, 'sourcing.opened', ['note' => __(':count penawaran dibuka.', ['count' => $valid->count()])]);
            } else {
                Audit::record('sourcing.negotiation_opened', $package, properties: ['note' => __(':count penawaran dibuka.', ['count' => $valid->count()])]);
                $this->refreshResults->execute($package);
            }

            return $package;
        });
    }

    /** @param Collection<int, SourcingItem> $items */
    private function open(Bid $bid, Collection $items): void
    {
        $envelope = $bid->envelope ?? throw new BusinessRuleException(__('Sampul penawaran tidak ditemukan.'));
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
            $bid->files->firstWhere('uuid', $file['uuid'])?->forceFill(['original_name' => $file['name'], 'mime' => $file['mime']])->save();
        }
    }
}
