<?php

namespace App\Filament\Admin\Resources\Budgets\Pages;

use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Budget\Models\Budget;
use App\Filament\Admin\Resources\Budgets\BudgetResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditBudget extends EditRecord
{
    use RunsActions;

    protected static string $resource = BudgetResource::class;

    /** @param Budget $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveBudget::class)->execute(auth()->user(), $data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return BudgetResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
