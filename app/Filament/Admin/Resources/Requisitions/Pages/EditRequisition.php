<?php

namespace App\Filament\Admin\Resources\Requisitions\Pages;

use App\Domain\Requisition\Actions\SaveRequisition;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\Resources\Requisitions\RequisitionForm;
use App\Filament\Admin\Resources\Requisitions\RequisitionResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRequisition extends EditRecord
{
    use RunsActions;

    protected static string $resource = RequisitionResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PurchaseRequisition $requisition */
        $requisition = $this->getRecord();

        return RequisitionForm::fill($requisition, $data);
    }

    /** @param PurchaseRequisition $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveRequisition::class)->execute(auth()->user(), $data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return RequisitionResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
