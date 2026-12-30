<?php

namespace App\Filament\Admin\Resources\Budgets\Pages;

use App\Domain\Budget\Actions\SaveBudget;
use App\Filament\Admin\Resources\Budgets\BudgetResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBudget extends CreateRecord
{
    use RunsActions;

    protected static string $resource = BudgetResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveBudget::class)->execute(auth()->user(), $data));
    }

    protected function getRedirectUrl(): string
    {
        return BudgetResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
