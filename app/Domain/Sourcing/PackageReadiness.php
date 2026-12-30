<?php

namespace App\Domain\Sourcing;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Enums\EvaluationMethod;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Tendering\Enums\TenderAccess;
use App\Domain\Tendering\TenderReadiness;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\Settings;

/** Kelengkapan paket sebelum dipublikasikan. */
class PackageReadiness
{
    public function __construct(private readonly Settings $settings, private readonly VendorInvitation $invitation, private readonly TenderReadiness $tender) {}

    /** @return list<string> Yang harus diperbaiki. Kosong berarti siap. */
    public function problems(SourcingPackage $package): array
    {
        $items = $package->items()->get();
        $participants = $package->participants()->with('vendor')->get();
        $minimum = $this->settings->integer('sourcing.min_invited_vendors');
        $evaluators = $package->members()->with('user')->get();
        $categories = array_values($items->map(fn (SourcingItem $item): int => $item->category_id)->unique()->all());

        return array_values(array_unique(array_filter([
            $items->isEmpty() ? __('Pilih minimal satu item PR.') : null,
            $package->submission_deadline === null ? __('Isi batas waktu penawaran.') : null,
            $package->submission_deadline?->isPast() ? __('Batas waktu penawaran sudah lewat.') : null,
            $package->access !== TenderAccess::Open && $participants->count() < $minimum ? __('Undang minimal :min vendor. Saat ini :count.', ['min' => $minimum, 'count' => $participants->count()]) : null,
            ...$participants->map(fn (SourcingParticipant $participant): ?string => $this->invitationProblem($participant, $categories))->all(),
            ...($package->isTender() ? $this->tender->problems($package) : []),
            $evaluators->isEmpty() ? __('Pilih minimal satu evaluator.') : null,
            ...$evaluators->map(fn (CommitteeMember $member): ?string => $member->user->is_active && $member->user->checkPermissionTo(Permission::EvaluationScore->value, 'web')
                ? null : __(':name tidak lagi berhak menilai penawaran.', ['name' => $member->user->name]))->all(),
            $this->weightProblem($package),
        ])));
    }

    /** @param list<int> $categories */
    private function invitationProblem(SourcingParticipant $participant, array $categories): ?string
    {
        try {
            $this->invitation->ensureInvitable($participant->vendor, $categories);
        } catch (BusinessRuleException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    private function weightProblem(SourcingPackage $package): ?string
    {
        $technical = $package->criteria()->where('stage', CriterionStage::Technical)->get();

        if ($technical->isEmpty()) {
            return $package->evaluation_method === EvaluationMethod::Weighted && bccomp($package->technical_weight, '0', 4) > 0
                ? __('Tambahkan kriteria teknis karena bobot teknis lebih dari 0%.') : null;
        }

        $total = $technical->reduce(fn (string $sum, EvaluationCriterion $criterion): string => bcadd($sum, (string) $criterion->weight, 4), '0');

        return bccomp($total, '100', 4) === 0 ? null : __('Total bobot kriteria teknis harus 100%. Saat ini :total%.', ['total' => rtrim(rtrim($total, '0'), '.')]);
    }
}
