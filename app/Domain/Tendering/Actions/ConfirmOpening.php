<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Actions\RefreshEvaluationResults;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\EnvelopeOpener;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Enums\OpeningStatus;
use App\Domain\Tendering\Models\BidOpening;
use App\Domain\Tendering\Models\BidOpeningConfirmation;
use App\Domain\Tendering\OpeningPlan;
use App\Domain\Tendering\TenderMinutes;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/**
 * Konfirmasi pembukaan oleh satu anggota panitia. Sampul baru terbuka pada konfirmasi kedua dari orang yang berbeda (PRD 4.6).
 * Aturan yang sama berlaku untuk sampul teknis, sampul harga, dan putaran negosiasi (K-12).
 */
class ConfirmOpening extends TenderAction
{
    public const int REQUIRED = 2;

    public function __construct(
        private readonly OpeningPlan $plan,
        private readonly EnvelopeOpener $opener,
        private readonly TenderMinutes $minutes,
        private readonly RefreshEvaluationResults $refreshResults,
        private readonly SourcingNotifier $notifier,
    ) {}

    public function execute(User $actor, SourcingPackage $package): BidOpening
    {
        $this->authorize($actor, 'evaluate', $package);

        return $this->transact($actor, function () use ($actor, $package): BidOpening {
            $package = $this->lock($package, SourcingStatus::Published, SourcingStatus::SubmissionClosed, SourcingStatus::Evaluation);
            $round = $this->lockCurrentRound($package);
            $this->ensureCleared($package, $actor);
            $kind = $this->ensureDue($package, $round);

            if ($package->status === SourcingStatus::Published) {
                $this->transition($package, SourcingStatus::SubmissionClosed, 'sourcing.closed');
            }

            $opening = BidOpening::query()->where(['round_id' => $round->id, 'envelope_kind' => $kind])->first()
                ?? (new BidOpening)->forceFill(['package_id' => $package->id, 'round_id' => $round->id, 'envelope_kind' => $kind, 'status' => OpeningStatus::Pending]);
            $opening->save();

            if ($opening->confirmations()->where('user_id', $actor->id)->exists()) {
                throw new BusinessRuleException(__('Anda sudah mengonfirmasi. Pembukaan memerlukan anggota panitia lain.'));
            }

            $opening->confirmations()->save((new BidOpeningConfirmation)->forceFill([
                'user_id' => $actor->id, 'confirmed_at' => now(), 'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            ]));
            Audit::record('sourcing.opening_confirmed', $package, properties: ['note' => $kind->label()]);

            // Konfirmasi anggota yang kemudian menyatakan konflik tidak dihitung.
            $cleared = $package->members()->get()->filter(fn (CommitteeMember $member): bool => $member->isCleared())->pluck('user_id');

            if ($opening->confirmations()->whereIn('user_id', $cleared)->count() < self::REQUIRED) {
                $this->notifier->committee($package, TemplateCode::TenderOpeningRequested, ['tahap' => $kind->label()], $actor->id);

                return $opening;
            }

            $this->open($actor, $package, $round, $opening);

            return $opening;
        });
    }

    private function ensureCleared(SourcingPackage $package, User $actor): void
    {
        if (! $package->members()->where('user_id', $actor->id)->firstOrFail()->isCleared()) {
            throw new BusinessRuleException(__('Isi pernyataan bebas konflik kepentingan lebih dulu.'));
        }
    }

    private function ensureDue(SourcingPackage $package, SourcingRound $round): EnvelopeKind
    {
        $kind = $this->plan->dueKind($package, $round) ?? throw new BusinessRuleException(match (true) {
            $package->isTwoEnvelope() && $package->technical_locked_at === null => __('Sampul harga baru dapat dibuka setelah evaluasi teknis dikunci.'),
            default => __('Penawaran putaran ini sudah dibuka.'),
        });
        $opensAt = $this->plan->opensAt($package, $round);

        if (now()->lt($opensAt)) {
            throw new BusinessRuleException(__('Penawaran baru dapat dibuka setelah :deadline.', ['deadline' => $this->notifier->time($opensAt)]));
        }

        if ($round->type === RoundType::Initial && $round->submittedCount() === 0) {
            throw new BusinessRuleException(__('Tidak ada penawaran yang masuk. Nyatakan tender ini gagal, lalu buat tender ulang bila masih dibutuhkan.'));
        }

        if ($round->opened_at !== null && $this->plan->qualifiedIds($package) === []) {
            throw new BusinessRuleException(__('Tidak ada peserta yang lulus evaluasi teknis. Sampul harga tetap tersegel, dan tender ini dinyatakan gagal.'));
        }

        return $kind;
    }

    private function open(User $actor, SourcingPackage $package, SourcingRound $round, BidOpening $opening): void
    {
        $isFirst = $round->opened_at === null;
        $opening->forceFill(['status' => OpeningStatus::Completed, 'opened_at' => now()])->save();

        if ($isFirst) {
            $round->forceFill(['opened_at' => now(), 'opened_by' => $actor->id])->save();
        }

        $count = $this->opener->open($package, $round, $opening->envelope_kind, $isFirst ? null : $this->plan->qualifiedIds($package))->count();
        $note = ['note' => __(':kind, :count penawaran dibuka.', ['kind' => $opening->envelope_kind->label(), 'count' => $count])];

        if ($isFirst) {
            $this->opener->recordHistory($package, $round);
        }

        if (! $isFirst) {
            // Nilai teknis sudah terkunci, sehingga hasil akhir langsung pasti begitu harga terbuka.
            $package->forceFill(['evaluation_locked_at' => now()])->save();
            Audit::record('sourcing.price_opened', $package, properties: $note);
            $this->refreshResults->execute($package);
        } elseif ($round->type === RoundType::Initial) {
            $this->transition($package, SourcingStatus::Opened, 'sourcing.opened', $note);
        } else {
            Audit::record('sourcing.negotiation_opened', $package, properties: $note);
            $this->refreshResults->execute($package);
        }

        $this->minutes->opening($actor, $package, $opening);
    }
}
