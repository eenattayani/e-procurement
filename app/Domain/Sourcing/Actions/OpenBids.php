<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Actions\RefreshEvaluationResults;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\EnvelopeOpener;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

/** Membuka semua sampul putaran terakhir setelah batas waktu server lewat. RFQ cukup dibuka satu petugas pengadaan. */
class OpenBids extends SourcingAction
{
    public function __construct(private readonly EnvelopeOpener $opener, private readonly RefreshEvaluationResults $refreshResults, private readonly SourcingNotifier $notifier) {}

    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);

        return $this->transact($actor, function () use ($actor, $package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Published, SourcingStatus::Closed, SourcingStatus::Evaluation);

            if ($package->isTender()) {
                throw new BusinessRuleException(__('Pembukaan tender memerlukan konfirmasi dua anggota panitia.'));
            }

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

            if ($round->submittedCount() === 0 && $round->type === RoundType::Initial) {
                throw new BusinessRuleException(__('Tidak ada penawaran yang masuk. Nyatakan RFQ ini gagal, lalu buat RFQ ulang bila masih dibutuhkan.'));
            }

            $round->forceFill(['opened_at' => now(), 'opened_by' => $actor->id])->save();
            $opened = $this->opener->open($package, $round, EnvelopeKind::Single);
            $this->opener->recordHistory($package, $round);

            if ($round->type === RoundType::Initial) {
                $this->transition($package, SourcingStatus::Evaluation, 'sourcing.opened', ['note' => __(':count penawaran dibuka.', ['count' => $opened->count()])]);
            } else {
                Audit::record('sourcing.negotiation_opened', $package, properties: ['note' => __(':count penawaran dibuka.', ['count' => $opened->count()])]);
                $this->refreshResults->execute($package);
            }

            return $package;
        });
    }
}
