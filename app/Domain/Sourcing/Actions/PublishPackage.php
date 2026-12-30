<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\PackageReadiness;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Sourcing\VendorInvitation;
use App\Domain\Tendering\Enums\TenderAccess;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Mengundang vendor dan mengunci isi, bobot, serta kriteria. */
class PublishPackage extends SourcingAction
{
    public function __construct(private readonly PackageReadiness $readiness, private readonly SourcingNotifier $notifier, private readonly VendorInvitation $invitation) {}

    public function execute(User $actor, SourcingPackage $package): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);

        return $this->transact($actor, function () use ($actor, $package): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Draft);
            $problems = $this->readiness->problems($package);

            if ($problems !== []) {
                throw new BusinessRuleException(implode(' ', $problems));
            }

            $package->forceFill(['published_at' => now()]);
            $this->transition($package, SourcingStatus::Published, 'sourcing.published');
            $package->participants()->update(['invited_at' => now()]);

            $round = $package->rounds()->make(['sequence' => 1, 'type' => RoundType::Initial, 'deadline' => $package->submission_deadline]);
            $round->forceFill(['created_by' => $actor->id])->save();
            // Peserta tender baru masuk putaran setelah mendaftar.
            $round->participants()->sync($package->isTender() ? [] : $package->participants()->pluck('id'));

            $this->notifier->participants($package, $package->isTender() ? TemplateCode::TenderInvited : TemplateCode::RfqInvited);

            if ($package->access === TenderAccess::Open) {
                $categories = array_values($package->items()->pluck('category_id')->unique()->map(intval(...))->all());
                $this->invitation->candidates($categories)->get()->each(fn (Vendor $vendor) => $this->notifier->vendor($package, $vendor, TemplateCode::TenderPublished));
            }

            $this->notifier->evaluators($package, $package->members()->with('user')->get()->toBase()->map(fn (CommitteeMember $member): User => $member->user)
                ->reject(fn (User $user): bool => $user->id === $actor->id)->values(), TemplateCode::EvaluatorAssigned);

            return $package;
        });
    }
}
