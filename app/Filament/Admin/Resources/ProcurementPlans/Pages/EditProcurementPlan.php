<?php

namespace App\Filament\Admin\Resources\ProcurementPlans\Pages;

use App\Domain\Planning\Actions\SaveProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\ProcurementPlanResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProcurementPlan extends EditRecord
{
    use RunsActions;

    protected static string $resource = ProcurementPlanResource::class;

    /** @param ProcurementPlan $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveProcurementPlan::class)->execute(auth()->user(), $data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return ProcurementPlanResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    /** Item dikelola di halaman detail. */
    public function getRelationManagers(): array
    {
        return [];
    }
}
