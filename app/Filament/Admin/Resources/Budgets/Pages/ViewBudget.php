<?php

namespace App\Filament\Admin\Resources\Budgets\Pages;

use App\Domain\Budget\Actions\AllocateBudget;
use App\Domain\Budget\Models\Budget;
use App\Filament\Admin\Resources\Budgets\BudgetResource;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Fields\MoneyInput;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewBudget extends ViewRecord
{
    use RunsActions;

    protected static string $resource = BudgetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allocate')->label(__('Ubah alokasi'))->authorize('update')
                ->modalDescription(__('Isi total alokasi yang baru, bukan tambahannya. Perubahan tercatat sebagai mutasi.'))
                ->schema([
                    MoneyInput::make('allocated')->label(__('Total alokasi baru'))->required()->default(fn (Budget $record): string => $record->allocated),
                    TextInput::make('reason')->label(__('Alasan'))->required()->maxLength(500),
                ])
                ->action(function (Budget $record, array $data): void {
                    self::runInModal(fn () => app(AllocateBudget::class)->execute(auth()->user(), $record, $data['allocated'], $data['reason']));
                    Notification::make()->success()->title(__('Alokasi diubah'))->send();
                    $this->redirect(BudgetResource::getUrl('view', ['record' => $record]));
                }),
            EditAction::make(),
        ];
    }
}
