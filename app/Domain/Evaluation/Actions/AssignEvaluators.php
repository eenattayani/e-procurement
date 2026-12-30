<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\CommitteeRole;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Models\BidOpeningConfirmation;
use App\Domain\Tendering\TenderReadiness;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Menetapkan evaluator sampai hasil evaluasi dikunci. Evaluator yang sudah menilai tidak dapat dihapus. */
class AssignEvaluators extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    /** @param list<int> $userIds */
    public function execute(User $actor, SourcingPackage $package, array $userIds, ?int $chairId = null): void
    {
        $this->authorize($actor, 'manage', $package);

        $this->transact($actor, function () use ($package, $userIds, $chairId): void {
            $package = $this->lock($package, SourcingStatus::Draft, SourcingStatus::Published, SourcingStatus::Closed, SourcingStatus::SubmissionClosed, SourcingStatus::Opened, SourcingStatus::Evaluation);

            if ($package->isScoringLocked()) {
                throw new BusinessRuleException(__('Hasil evaluasi sudah dikunci.'));
            }

            if ($userIds === [] && $package->status !== SourcingStatus::Draft) {
                throw new BusinessRuleException(__('Pilih minimal satu evaluator.'));
            }

            if ($package->isTender() && $package->status !== SourcingStatus::Draft && (count($userIds) < TenderReadiness::MIN_COMMITTEE || ! in_array($chairId, $userIds, true))) {
                throw new BusinessRuleException(__('Panitia tender minimal :min orang dengan satu ketua.', ['min' => TenderReadiness::MIN_COMMITTEE]));
            }

            $existing = $package->members()->with('user')->get()->toBase()->keyBy('user_id');

            $existing->except($userIds)->each(function (CommitteeMember $member): void {
                if ($member->scores()->exists()) {
                    throw new BusinessRuleException(__(':name sudah menilai, sehingga tidak dapat dihapus.', ['name' => $member->user?->name]));
                }

                if (BidOpeningConfirmation::query()->where('user_id', $member->user_id)->whereIn('opening_id', $member->package()->firstOrFail()->openings()->select('id'))->exists()) {
                    throw new BusinessRuleException(__(':name sudah mengonfirmasi pembukaan, sehingga tidak dapat dihapus.', ['name' => $member->user?->name]));
                }

                $member->delete();
            });

            $added = User::query()->whereKey(array_values(array_diff($userIds, $existing->keys()->all())))->get();

            foreach ($added as $user) {
                if (! $user->is_active || ! $user->checkPermissionTo(Permission::EvaluationScore->value, 'web')) {
                    throw new BusinessRuleException(__(':name tidak berhak menilai penawaran.', ['name' => $user->name]));
                }

                $package->members()->create(['user_id' => $user->id]);
            }

            foreach ($package->members()->get() as $member) {
                $member->fill(['role' => $member->user_id === $chairId ? CommitteeRole::Chair : CommitteeRole::Member])->save();
            }

            if ($package->status !== SourcingStatus::Draft && $added->isNotEmpty()) {
                $this->notifier->evaluators($package, $added->toBase(), TemplateCode::EvaluatorAssigned);
            }
        });
    }
}
