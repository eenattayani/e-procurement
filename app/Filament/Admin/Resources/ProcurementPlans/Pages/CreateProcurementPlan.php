<?php

namespace App\Filament\Admin\Resources\ProcurementPlans\Pages;

use App\Domain\Planning\Actions\SaveProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\ProcurementPlanResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProcurementPlan extends CreateRecord
{
    use RunsActions;

    protected static string $resource = ProcurementPlanResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveProcurementPlan::class)->execute(auth()->user(), $data));
    }

    protected function getRedirectUrl(): string
    {
        return ProcurementPlanResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
