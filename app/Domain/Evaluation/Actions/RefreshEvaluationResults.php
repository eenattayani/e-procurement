<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Enums\EvaluationMethod;
use App\Domain\Evaluation\EvaluationCalculator;
use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Actions\Action;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Support\Collection;

/** Menghitung ulang hasil dari nilai yang terkunci dan harga terakhir yang sah. Dipanggil saat evaluasi dikunci dan setelah negosiasi dibuka (K-25). */
class RefreshEvaluationResults extends Action
{
    public function __construct(private readonly EvaluationCalculator $calculator, private readonly LatestOffers $offers, private readonly AuditContext $context) {}

    public function execute(SourcingPackage $package): void
    {
        $this->transact($this->context->actor(), function () use ($package): void {
            if (! $package->isScoringLocked()) {
                throw new BusinessRuleException(__('Hasil evaluasi belum dikunci.'));
            }

            $prices = $this->offers->prices($package);
            // Pada dua sampul, peserta yang gugur teknis tetap punya hasil walau harganya tidak pernah dibuka.
            $participants = array_values($this->offers->openedBids($package)->map(fn (Bid $bid): int => $bid->participant_id)->unique()->all());
            $assessments = $this->assessments($package, $participants);
            $scopes = $package->award_mode === AwardMode::Item ? $package->items()->pluck('id')->all() : [null];
            $package->results()->delete();

            foreach ($scopes as $itemId) {
                $candidates = [];

                foreach ($participants as $participantId) {
                    $rows = $prices[$participantId] ?? [];
                    $candidates[$participantId] = [...$assessments[$participantId], 'price' => $itemId === null && $rows !== []
                        ? array_reduce($rows, fn (Money $sum, BidItemPrice $price): Money => $sum->add(Money::of($price->total)), Money::zero())
                        : ($itemId !== null && isset($rows[$itemId]) ? Money::of($rows[$itemId]->total) : null)];
                }

                $results = $this->calculator->rank($candidates, $package->technical_weight, $package->price_weight, $package->technical_minimum, $package->evaluation_method === EvaluationMethod::LowestPrice);

                foreach ($results as $participantId => $result) {
                    $package->results()->save((new EvaluationResult)->forceFill([...$result, 'participant_id' => $participantId, 'sourcing_item_id' => $itemId]));
                }
            }
        });
    }

    /**
     * Hanya nilai dari evaluator yang bebas konflik. Satu tanda gugur administrasi sudah menggugurkan peserta.
     *
     * @param  list<int>  $participantIds
     * @return array<int, array{administrative_passed: bool, technical_score: string|null}>
     */
    private function assessments(SourcingPackage $package, array $participantIds): array
    {
        $scores = EvaluationScore::query()->with('criterion')
            ->whereIn('member_id', $package->members()->where('has_conflict', false)->select('id'))->get()->toBase()
            ->groupBy('participant_id');
        $result = [];

        foreach ($participantIds as $id) {
            /** @var Collection<int, EvaluationScore> $own */
            $own = $scores->get($id, collect());
            [$technical, $administrative] = $own->partition(fn (EvaluationScore $score): bool => $score->criterion->stage === CriterionStage::Technical);

            $result[$id] = [
                'administrative_passed' => $administrative->every(fn (EvaluationScore $score): bool => $score->passed === true),
                'technical_score' => $this->calculator->technicalScore(array_values($technical->groupBy('member_id')->map(
                    fn (Collection $rows): array => array_values($rows->map(fn (EvaluationScore $score): array => ['weight' => (string) $score->criterion->weight, 'score' => (string) $score->score])->all()),
                )->all())),
            ];
        }

        return $result;
    }
}
