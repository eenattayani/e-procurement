<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Sourcing\Actions\SourcingAction;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;

abstract class TenderAction extends SourcingAction
{
    protected function module(): Module
    {
        return Module::Tendering;
    }

    protected function lock(SourcingPackage $package, SourcingStatus ...$allowed): SourcingPackage
    {
        $package = parent::lock($package, ...$allowed);

        return $package->isTender() ? $package : throw new BusinessRuleException(__('Aksi ini hanya untuk tender.'));
    }
}
