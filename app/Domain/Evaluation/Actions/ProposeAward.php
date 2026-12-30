<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Mengusulkan pemenang per paket atau per item, lalu mengirimnya ke mesin approval. */
class ProposeAward extends SourcingAction
{
    public function __construct(private readonly LatestOffers $offers, private readonly VendorEligibility $eligibility, private readonly SubmitForApproval $submit) {}

    /** @param array<string, mixed> $data `winners` berisi ID item paket (atau 0 untuk seluruh paket) dan ID pesertanya */
    public function execute(User $actor, SourcingPackage $package, array $data): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);
        $validated = Validator::make($data, ['winners' => ['required', 'array'], 'winners.*' => ['nullable', 'integer'], 'reason' => ['nullable', 'string', 'max:1000']],
            attributes: ['winners' => __('Pemenang'), 'reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Evaluation);

            if ($package->evaluation_locked_at === null) {
                throw new BusinessRuleException(__('Kunci hasil evaluasi lebih dulu.'));
            }

            if ($this->lockCurrentRound($package)->opened_at === null) {
                throw new BusinessRuleException(__('Buka dulu penawaran putaran negosiasi yang sedang berjalan.'));
            }

            $selected = $this->selected($package, $validated['winners']);
            $reason = $validated['reason'] ?? null;

            if (blank($reason) && $selected->contains(fn (EvaluationResult $result): bool => $result->rank !== 1)) {
                throw ValidationException::withMessages(['reason' => __('Tulis alasan karena pemenang yang dipilih bukan peringkat 1.')]);
            }

            if (blank($reason) && $package->objections()->where('status', ObjectionStatus::Accepted)->exists()) {
                throw ValidationException::withMessages(['reason' => __('Tulis alasan pemilihan setelah sanggahan diterima.')]);
            }

            $this->store($actor, $package, $selected, $reason);
            $this->transition($package, SourcingStatus::AwardApproval, 'sourcing.award_proposed', ['note' => $reason]);
            $this->submit->execute($actor, $package);

            return $package;
        });
    }

    /**
     * @param  array<array-key, mixed>  $winners
     * @return Collection<int, EvaluationResult>
     */
    private function selected(SourcingPackage $package, array $winners): Collection
    {
        $results = $package->results()->with('item')->whereNotNull('rank')->get()->toBase()->groupBy(fn (EvaluationResult $result): int => $result->sourcing_item_id ?? 0);

        if ($results->isEmpty()) {
            throw new BusinessRuleException(__('Tidak ada peserta yang lulus. Nyatakan paket ini gagal.'));
        }

        // Item tanpa peserta yang lulus tidak memiliki pemenang, dan jumlahnya kembali ke PR setelah disetujui.
        return $results->map(fn (Collection $candidates, int $scope): EvaluationResult => $candidates->firstWhere('participant_id', (int) ($winners[$scope] ?? 0))
            ?? throw ValidationException::withMessages(["winners.{$scope}" => $scope === 0
                ? __('Pilih pemenang dari peserta yang lulus evaluasi.')
                : __('Pilih pemenang untuk ":item" dari peserta yang lulus evaluasi.', ['item' => $candidates->first()?->item?->description])]))->values();
    }

    /** @param Collection<int, EvaluationResult> $selected */
    private function store(User $actor, SourcingPackage $package, Collection $selected, ?string $reason): void
    {
        $prices = $this->offers->prices($package);
        $participants = $package->participants()->with('vendor')->get()->keyBy('id');
        $proposal = (int) $package->awards()->max('proposal') + 1;

        foreach ($selected->groupBy('participant_id') as $participantId => $results) {
            /** @var SourcingParticipant $participant */
            $participant = $participants->get($participantId);
            $this->eligibility->ensureEligible($participant->vendor);

            $award = (new Award)->forceFill([
                'package_id' => $package->id, 'vendor_id' => $participant->vendor_id, 'proposal' => $proposal, 'total' => '0', 'status' => AwardStatus::Proposed, 'proposed_by' => $actor->id,
                'reason_not_first' => $results->contains(fn (EvaluationResult $result): bool => $result->rank !== 1) ? $reason : null,
            ]);
            $award->save();
            $total = Money::zero();

            foreach ($results as $result) {
                $lines = $package->award_mode === AwardMode::Package ? $prices[$participantId] : [$prices[$participantId][(int) $result->sourcing_item_id]];

                foreach ($lines as $price) {
                    $award->items()->save((new AwardItem)->forceFill([...$price->only(['sourcing_item_id', 'quantity', 'unit_price', 'discount', 'total']), 'rank' => $result->rank]));
                    $total = $total->add(Money::of($price->total));
                }
            }

            $award->forceFill(['total' => $total->amount])->save();
        }
    }
}
