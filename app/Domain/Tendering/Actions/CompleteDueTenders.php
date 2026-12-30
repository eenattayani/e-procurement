<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Support\Exceptions\BusinessRuleException;

/** Jadwal yang menyelesaikan tender dengan masa sanggah habis dan tanpa sanggahan terbuka. */
class CompleteDueTenders extends TenderAction
{
    public function __construct(private readonly CompleteTender $complete) {}

    public function execute(): int
    {
        $due = SourcingPackage::query()->where('status', SourcingStatus::Objection)
            ->whereHas('tender', fn ($tender) => $tender->where('objection_ends_at', '<=', now()))
            ->whereDoesntHave('objections', fn ($objections) => $objections->where('status', ObjectionStatus::Submitted))->orderBy('id')->get();

        return $due->filter(function (SourcingPackage $package): bool {
            try {
                $this->complete->execute(null, $package);
            } catch (BusinessRuleException) {
                // Keadaannya berubah setelah daftar dibaca. Jadwal berikutnya memeriksa lagi.
                return false;
            }

            return true;
        })->count();
    }
}
