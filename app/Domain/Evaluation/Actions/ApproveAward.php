<?php

namespace App\Domain\Evaluation\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingAllocation;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;

/** Dijalankan mesin approval setelah tingkat terakhir setuju. Kelayakan pemenang diperiksa lagi (K-26). */
class ApproveAward extends SourcingAction
{
    public function __construct(
        private readonly AuditContext $context,
        private readonly VendorEligibility $eligibility,
        private readonly SourcingAllocation $allocation,
        private readonly SourcingNotifier $notifier,
        private readonly LatestOffers $offers,
    ) {}

    public function execute(ApprovalRequest $request, SourcingPackage $package): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($package)) {
            throw new BusinessRuleException(__('Pemenang belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($package): void {
            $awards = $package->awards()->with('vendor')->where('status', AwardStatus::Proposed)->get();

            foreach ($awards as $award) {
                $this->eligibility->ensureEligible($award->vendor);
                $award->forceFill(['status' => AwardStatus::Approved, 'decided_at' => now()])->save();
            }

            $this->transition($package, SourcingStatus::Awarded, 'sourcing.awarded', ['note' => $awards->map(fn (Award $award): string => (string) $award->vendor?->name)->implode(', ')]);

            $awarded = AwardItem::query()->whereIn('award_id', $awards->modelKeys())->pluck('sourcing_item_id');
            $unawarded = $package->items()->whereKeyNot($awarded->all())->pluck('id')->map(intval(...))->all();

            if ($unawarded !== []) {
                $this->allocation->release($package, array_values($unawarded), $package->number);
            }

            $bidders = $this->offers->openedBids($package)->pluck('participant_id')->unique();
            $winners = $awards->pluck('vendor_id');

            foreach ($package->participants()->with('vendor')->whereKey($bidders->all())->get() as $participant) {
                $this->notifier->participant($package, $participant, TemplateCode::RfqResult, ['hasil' => $winners->contains($participant->vendor_id) ? __('Terpilih') : __('Belum terpilih')]);
            }
        });
    }
}
