<?php

namespace App\Filament\Admin\Resources\ProcurementPlans\Pages;

use App\Filament\Admin\Resources\ProcurementPlans\ProcurementPlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProcurementPlans extends ListRecords
{
    protected static string $resource = ProcurementPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
