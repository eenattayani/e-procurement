<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Master\BusinessCalendar;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Tendering\Models\TenderDetail;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Mengumumkan nama pemenang tanpa nilai (K-13), lalu memulai masa sanggah atau langsung menyelesaikan tender. */
class AnnounceWinner extends TenderAction
{
    public function __construct(private readonly BusinessCalendar $calendar, private readonly CompleteTender $complete, private readonly SourcingNotifier $notifier) {}

    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);

        return $this->transact($actor, function () use ($actor, $package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Awarded);

            if ($package->objections()->where('status', ObjectionStatus::Submitted)->exists()) {
                throw new BusinessRuleException(__('Masih ada sanggahan yang belum dijawab.'));
            }

            /** @var TenderDetail $detail */
            $detail = $package->tender()->firstOrFail();
            $now = now();
            $ends = $detail->objection_days === 0 ? null : $this->calendar->endOfBusinessDay($now, $detail->objection_days);
            $detail->forceFill(['announced_at' => $now, 'objection_ends_at' => $ends])->save();
            $awards = $package->awards()->with('vendor')->where('status', AwardStatus::Approved)->get();
            $names = $awards->map(fn (Award $award): string => (string) $award->vendor?->name)->unique()->implode(', ');

            if ($ends === null) {
                $this->complete->execute($actor, $package);
                $package->refresh();
            } else {
                $this->transition($package, SourcingStatus::Objection, 'sourcing.announced', ['note' => __('Masa sanggah sampai :time.', ['time' => $this->notifier->time($ends)])]);
            }

            foreach ($package->participants()->with('vendor')->where('status', ParticipantStatus::Registered)->get() as $participant) {
                $this->notifier->participant($package, $participant, TemplateCode::TenderAnnounced, [
                    'pemenang' => $names, 'hasil' => $awards->contains('vendor_id', $participant->vendor_id) ? __('Terpilih') : __('Belum terpilih'),
                    'sanggah' => $ends === null ? __('tidak ada') : __('sampai :time', ['time' => $this->notifier->time($ends)]),
                ]);
            }

            return $package;
        });
    }
}
