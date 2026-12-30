<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Templates\TemplateCode;

/** Jadwal yang memperbarui status dan memberi tahu petugas. Penerimaan penawaran sudah berhenti pada batas waktu walau jadwal ini terlambat. */
class CloseDuePackages extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier, private readonly Modules $modules) {}

    public function execute(): int
    {
        $due = SourcingPackage::query()->when(! $this->modules->isEnabled(Module::Tendering), fn ($query) => $query->where('type', SourcingType::Rfq))
            ->where('status', SourcingStatus::Published)->where('submission_deadline', '<=', now())->orderBy('id')->get();

        return $due->filter(fn (SourcingPackage $package): bool => $this->transact(null, function () use ($package): bool {
            $package = $this->lock($package);

            if ($package->status !== SourcingStatus::Published || $package->acceptsBids()) {
                return false;
            }

            $this->transition($package, $package->type->closedStatus(), 'sourcing.closed');
            $this->notifier->owner($package, TemplateCode::RfqClosed, ['jumlah' => (string) $this->lockCurrentRound($package)->submittedCount()]);

            if ($package->isTender()) {
                $this->notifier->committee($package, TemplateCode::TenderOpeningRequested, ['tahap' => $package->isTwoEnvelope() ? EnvelopeKind::Technical->label() : EnvelopeKind::Single->label()]);
            }

            return true;
        }))->count();
    }
}
