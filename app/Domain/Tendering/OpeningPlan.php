<?php

namespace App\Domain\Tendering;

use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Domain\Tendering\Enums\ScheduleStage;
use Illuminate\Support\Carbon;

/** Menentukan sampul mana yang berikutnya boleh dibuka, dan kapan (K-12). Dipakai Action dan layar. */
class OpeningPlan
{
    /** Null berarti tidak ada sampul yang menunggu dibuka. */
    public function dueKind(SourcingPackage $package, SourcingRound $round): ?EnvelopeKind
    {
        if ($round->opened_at === null) {
            return match (true) {
                ! $package->isTwoEnvelope() => EnvelopeKind::Single,
                $round->type === RoundType::Negotiation => EnvelopeKind::Price,
                default => EnvelopeKind::Technical,
            };
        }

        $awaitsPrice = $package->isTwoEnvelope() && $package->status === SourcingStatus::Evaluation && $package->technical_locked_at !== null && $package->evaluation_locked_at === null;

        return $awaitsPrice ? EnvelopeKind::Price : null;
    }

    /** Batas waktu putaran, atau jadwal pembukaan bila lebih akhir. */
    public function opensAt(SourcingPackage $package, SourcingRound $round): Carbon
    {
        $scheduled = $round->type === RoundType::Initial ? $package->scheduledAt(ScheduleStage::Opening) : null;

        return $scheduled !== null && $scheduled->gt($round->deadline) ? $scheduled : $round->deadline;
    }

    /** @return list<int> Peserta yang lulus evaluasi teknis terkunci */
    public function qualifiedIds(SourcingPackage $package): array
    {
        return array_values(array_map(intval(...), $package->results()->where('technical_passed', true)->distinct()->pluck('participant_id')->all()));
    }
}
