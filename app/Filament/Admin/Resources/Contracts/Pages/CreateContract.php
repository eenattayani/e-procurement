<?php

namespace App\Filament\Admin\Resources\Contracts\Pages;

use App\Domain\Contract\Actions\SaveContract;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateContract extends CreateRecord
{
    use RunsActions;

    protected static string $resource = ContractResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveContract::class)->execute(auth()->user(), $data));
    }

    protected function getRedirectUrl(): string
    {
        return ContractResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
