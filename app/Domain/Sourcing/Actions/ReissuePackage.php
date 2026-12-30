<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Sourcing\SourcingAllocation;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Exceptions\BusinessRuleException;

/**
 * RFQ ulang sebagai paket baru. Dari paket yang sudah ada pemenangnya, hanya jumlah yang belum dipesan yang diambil,
 * misalnya karena PO dibatalkan.
 */
class ReissuePackage extends SourcingAction
{
    public function __construct(private readonly SourcingAllocation $allocation, private readonly VendorEligibility $eligibility, private readonly SavePackage $savePackage) {}

    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);

        return $this->transact($actor, function () use ($actor, $package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Failed, SourcingStatus::Cancelled, SourcingStatus::Awarded);

            if ($package->status === SourcingStatus::Awarded) {
                $this->allocation->release($package, note: __('RFQ ulang'));
            }

            $available = $this->allocation->availableItems()->whereIn('id', $package->sources()->select('pr_item_id'))->orderBy('id')->pluck('id')->all();

            if ($available === []) {
                throw new BusinessRuleException(__('Tidak ada sisa item PR yang dapat diadakan ulang.'));
            }

            $criteria = $package->criteria()->get()->groupBy(fn (EvaluationCriterion $criterion): string => $criterion->stage->value);

            return $this->savePackage->execute($actor, [
                ...$package->only(['title', 'description', 'evaluation_method', 'award_mode']),
                'technical_weight' => bcadd($package->technical_weight, '0', 2), 'technical_minimum' => bcadd($package->technical_minimum, '0', 2),
                'pr_item_ids' => $available,
                'vendor_ids' => $package->participants()->with('vendor')->get()->filter(fn (SourcingParticipant $participant): bool => $this->eligibility->isEligible($participant->vendor))->pluck('vendor_id')->values()->all(),
                'evaluator_ids' => $package->members()->where(fn ($query) => $query->whereNull('has_conflict')->orWhere('has_conflict', false))->pluck('user_id')->all(),
                'administrative_criteria' => $criteria->get(CriterionStage::Administrative->value)?->map(fn (EvaluationCriterion $criterion): array => ['name' => $criterion->name])->values()->all() ?? [],
                'technical_criteria' => $criteria->get(CriterionStage::Technical->value)?->map(fn (EvaluationCriterion $criterion): array => ['name' => $criterion->name, 'weight' => bcadd((string) $criterion->weight, '0', 2)])->values()->all() ?? [],
            ], parent: $package);
        });
    }
}
