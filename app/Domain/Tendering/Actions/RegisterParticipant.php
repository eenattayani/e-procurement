<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Sourcing\VendorInvitation;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Enums\TenderAccess;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

/** Vendor mendaftar sebagai peserta. Tender terbatas hanya menerima vendor yang diundang. */
class RegisterParticipant extends TenderAction
{
    public function __construct(private readonly VendorInvitation $invitation) {}

    public function execute(VendorUser $actor, SourcingPackage $package): SourcingParticipant
    {
        $this->authorize($actor, 'register', $package);

        return $this->transact($actor, function () use ($actor, $package): SourcingParticipant {
            $package = $this->lock($package, SourcingStatus::Published);
            $deadline = $package->scheduledAt(ScheduleStage::Registration);

            if ($deadline === null || now()->gte($deadline)) {
                throw new BusinessRuleException(__('Batas pendaftaran sudah lewat.'));
            }

            $vendor = Vendor::query()->findOrFail($actor->vendor_id);
            $participant = $package->participants()->where('vendor_id', $vendor->id)->first();

            if ($participant === null && $package->access !== TenderAccess::Open) {
                throw new BusinessRuleException(__('Tender ini hanya untuk vendor yang diundang.'));
            }

            if ($participant?->status === ParticipantStatus::Registered) {
                throw new BusinessRuleException(__('Perusahaan Anda sudah terdaftar.'));
            }

            $this->invitation->ensureInvitable($vendor, array_values($package->items()->pluck('category_id')->unique()->map(intval(...))->all()));

            $participant ??= $package->participants()->make(['vendor_id' => $vendor->id]);
            $participant->forceFill(['status' => ParticipantStatus::Registered, 'registered_at' => now(), 'registered_by' => $actor->id])->save();
            $this->lockCurrentRound($package)->participants()->syncWithoutDetaching([$participant->id]);
            Audit::record('sourcing.participant_registered', $package, properties: ['note' => $vendor->name]);

            return $participant;
        });
    }
}
