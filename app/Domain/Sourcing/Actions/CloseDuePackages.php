<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Templates\TemplateCode;

/** Jadwal yang memperbarui status dan memberi tahu petugas. Penerimaan penawaran sudah berhenti pada batas waktu walau jadwal ini terlambat. */
class CloseDuePackages extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    public function execute(): int
    {
        $due = SourcingPackage::query()->where('status', SourcingStatus::Published)->where('submission_deadline', '<=', now())->orderBy('id')->get();

        return $due->filter(fn (SourcingPackage $package): bool => $this->transact(null, function () use ($package): bool {
            $package = $this->lock($package);

            if ($package->status !== SourcingStatus::Published || $package->acceptsBids()) {
                return false;
            }

            $this->transition($package, SourcingStatus::Closed, 'sourcing.closed');
            $this->notifier->owner($package, TemplateCode::RfqClosed, ['jumlah' => (string) $this->lockCurrentRound($package)->submittedCount()]);

            return true;
        }))->count();
    }
}
