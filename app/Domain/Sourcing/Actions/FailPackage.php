<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingAllocation;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** Menghentikan paket sebagai gagal atau batal. Jumlah PR kembali tersedia, dan sampul yang belum dibuka tetap tersegel. */
class FailPackage extends SourcingAction
{
    public function __construct(private readonly SourcingAllocation $allocation, private readonly SourcingNotifier $notifier) {}

    public function execute(User $actor, SourcingPackage $package, SourcingStatus $outcome, ?string $reason): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($package, $outcome, $reason): SourcingPackage {
            $package = $this->lock($package);

            if (! in_array($outcome, [SourcingStatus::Failed, SourcingStatus::Cancelled], true)) {
                throw new BusinessRuleException(__('Hasil akhir paket tidak dikenal.'));
            }

            // Paket yang batas waktunya lewat boleh dinyatakan gagal walau jadwal penutupan belum berjalan.
            if ($outcome === SourcingStatus::Failed && $package->status === SourcingStatus::Published && ! $package->acceptsBids()) {
                $this->transition($package, $package->type->closedStatus(), 'sourcing.closed');
            }

            $wasPublished = $package->published_at !== null;
            $package->forceFill(['close_reason' => $reason]);
            $this->transition($package, $outcome, "sourcing.{$outcome->value}", ['note' => $reason]);
            $this->allocation->release($package, note: $package->number);

            if ($wasPublished) {
                $this->notifier->participants($package, TemplateCode::RfqEnded, ['hasil' => $outcome->label()]);
            }

            return $package;
        });
    }
}
