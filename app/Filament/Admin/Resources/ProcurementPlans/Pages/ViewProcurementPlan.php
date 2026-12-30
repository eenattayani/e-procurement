<?php

namespace App\Filament\Admin\Resources\ProcurementPlans\Pages;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Planning\Actions\AllocatePlanBudgets;
use App\Domain\Planning\Actions\CancelPlan;
use App\Domain\Planning\Actions\RevisePlan;
use App\Domain\Planning\Actions\SubmitPlan;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\ProcurementPlans\ProcurementPlanResource;
use App\Filament\Shared\Display;
use App\Filament\Shared\Fields\MoneyInput;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewProcurementPlan extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = ProcurementPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->decisionActions(),
            Action::make('submit')->label(__('Ajukan'))->authorize('update')->requiresConfirmation()
                ->modalDescription(__('Rencana tidak dapat diubah selama menunggu persetujuan.'))
                ->action(fn (ProcurementPlan $record) => $this->perform($record, fn () => app(SubmitPlan::class)->execute(auth()->user(), $record), __('Rencana diajukan'))),
            Action::make('allocateBudgets')->label(__('Alokasikan anggaran'))->authorize('allocate')
                ->modalDescription(__('Satu pos anggaran untuk setiap kategori dan sumber. Isi total alokasinya, bukan tambahannya.'))
                ->modalWidth('5xl')
                ->fillForm(fn (ProcurementPlan $record): array => ['allocations' => array_map(
                    fn (array $row): array => [...$row, 'info' => "{$row['category']} / {$row['funding_source']}", 'planned' => Display::money($row['planned'])],
                    app(AllocatePlanBudgets::class)->proposals($record),
                )])
                ->schema([
                    Repeater::make('allocations')->label(__('Alokasi'))->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)->columns(4)->schema([
                        Hidden::make('category_id'),
                        Hidden::make('funding_source'),
                        TextInput::make('info')->label(__('Kategori dan sumber'))->disabled(),
                        TextInput::make('planned')->label(__('Rencana'))->disabled(),
                        TextInput::make('code')->label(__('Kode anggaran'))->required()->maxLength(50),
                        MoneyInput::make('allocated')->label(__('Alokasi'))->required(),
                    ]),
                ])
                ->action(fn (ProcurementPlan $record, array $data) => $this->perform($record, fn () => app(AllocatePlanBudgets::class)->execute(auth()->user(), $record, $data['allocations']), __('Anggaran dialokasikan'))),
            EditAction::make()->label(__('Ubah catatan')),
            Action::make('revise')->label(__('Buat revisi'))->authorize('revise')
                ->modalDescription(__('Rencana ini tetap berlaku sampai revisinya disetujui.'))
                ->schema([Textarea::make('reason')->label(__('Alasan revisi'))->required()->maxLength(1000)])
                ->action(function (ProcurementPlan $record, array $data): void {
                    $revision = self::runInModal(fn () => app(RevisePlan::class)->execute(auth()->user(), $record, $data['reason']));
                    Notification::make()->success()->title(__('Revisi dibuat'))->send();
                    $this->redirect(ProcurementPlanResource::getUrl('view', ['record' => $revision]));
                }),
            Action::make('cancel')->label(__('Batalkan'))->color('danger')->authorize('cancel')
                ->schema([Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000)])
                ->action(fn (ProcurementPlan $record, array $data) => $this->perform($record, fn () => app(CancelPlan::class)->execute(auth()->user(), $record, $data['reason']), __('Rencana dibatalkan'))),
        ];
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        /** @var ProcurementPlan $plan */
        $plan = $this->getRecord();

        return $plan->approvalRequests()->where('status', ApprovalStatus::Pending)->first();
    }

    /** @param Closure(): mixed $callback */
    private function perform(ProcurementPlan $plan, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(ProcurementPlanResource::getUrl('view', ['record' => $plan]));
    }
}
