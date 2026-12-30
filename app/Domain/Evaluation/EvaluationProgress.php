<?php

namespace App\Domain\Evaluation;

use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\TenderReadiness;

/** Kelengkapan penilaian sebelum hasil dikunci. */
class EvaluationProgress
{
    public function __construct(private readonly LatestOffers $offers) {}

    /** @return list<int> Peserta yang penawarannya sudah dibuka */
    public function participantIds(SourcingPackage $package): array
    {
        return array_values($this->offers->openedBids($package)->map(fn (Bid $bid): int => $bid->participant_id)->unique()->all());
    }

    /** @return list<string> */
    public function problems(SourcingPackage $package): array
    {
        $members = $package->members()->with('user')->get();
        $cleared = $members->filter(fn (CommitteeMember $member): bool => $member->isCleared());
        $expected = $package->criteria()->count() * count($this->participantIds($package));
        $done = EvaluationScore::query()->whereIn('member_id', $cleared->modelKeys())->selectRaw('member_id, COUNT(*) as total')->groupBy('member_id')->toBase()->pluck('total', 'member_id');

        return array_values(array_filter([
            $cleared->isEmpty() ? __('Belum ada evaluator yang menyatakan bebas konflik kepentingan.') : null,
            // Setelah dikunci panitia tidak dapat diganti, padahal sampul harga dan negosiasi masih perlu dua orang.
            $package->isTender() && $cleared->isNotEmpty() && $cleared->count() < TenderReadiness::MIN_COMMITTEE
                ? __('Minimal :min anggota panitia harus bebas konflik kepentingan. Tambahkan anggota lain.', ['min' => TenderReadiness::MIN_COMMITTEE]) : null,
            ...$members->map(fn (CommitteeMember $member): ?string => match (true) {
                $member->has_conflict === null => __(':name belum mengisi pernyataan konflik kepentingan.', ['name' => $member->user?->name]),
                $member->isCleared() && (int) ($done[$member->id] ?? 0) < $expected => __(':name belum menyelesaikan penilaian (:done dari :expected).', [
                    'name' => $member->user?->name, 'done' => (int) ($done[$member->id] ?? 0), 'expected' => $expected,
                ]),
                default => null,
            })->all(),
        ]));
    }
}
