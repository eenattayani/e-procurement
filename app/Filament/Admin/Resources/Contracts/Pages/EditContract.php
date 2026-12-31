<?php

namespace App\Filament\Admin\Resources\Contracts\Pages;

use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\Models\Contract;
use App\Filament\Admin\Resources\Contracts\ContractForm;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditContract extends EditRecord
{
    use RunsActions;

    protected static string $resource = ContractResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Contract $contract */
        $contract = $this->getRecord();

        return ContractForm::fill($contract);
    }

    /** @param Contract $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveContract::class)->execute(auth()->user(), $data, $record));
    }

    public function getRelationManagers(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return ContractResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
