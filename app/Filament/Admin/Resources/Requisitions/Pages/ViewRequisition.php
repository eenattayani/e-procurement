<?php

namespace App\Filament\Admin\Resources\Requisitions\Pages;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Actions\CancelRequisition;
use App\Domain\Requisition\Actions\CloseRequisitionRemainder;
use App\Domain\Requisition\Actions\CopyRequisition;
use App\Domain\Requisition\Actions\RequestMethodChange;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\ProcurementMethodSelector;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingAllocation;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Admin\Resources\Requisitions\RequisitionResource;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewRequisition extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = RequisitionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->decisionActions(),
            Action::make('submit')->label(__('Ajukan'))->authorize('update')->requiresConfirmation()
                ->modalDescription(__('PR tidak dapat diubah setelah diajukan, kecuali penyetuju meminta revisi.'))
                ->action(fn (PurchaseRequisition $record) => $this->perform($record, fn () => app(SubmitRequisition::class)->execute(auth()->user(), $record), __('PR diajukan'))),
            EditAction::make(),
            $this->sourceAction('source', SourcingType::Rfq, SourcingResource::class),
            $this->sourceAction('tender', SourcingType::Tender, TenderResource::class),
            Action::make('order')->label(__('Buat PO'))
                ->visible(fn (PurchaseRequisition $record): bool => $record->method === ProcurementMethod::Direct && Gate::allows('create', PurchaseOrder::class)
                    && in_array($record->status, [RequisitionStatus::Approved, RequisitionStatus::InSourcing, RequisitionStatus::PartiallyOrdered], true))
                ->url(fn (PurchaseRequisition $record): string => PurchaseOrderResource::getUrl('create', ['requisition' => $record->id])),
            Action::make('changeMethod')->label(__('Ganti metode'))->color('gray')->authorize('changeMethod')
                ->modalDescription(__('Metode baru berlaku setelah disetujui.'))
                ->schema([
                    Select::make('method')->label(__('Metode baru'))->required()->options(fn (PurchaseRequisition $record): array => app(ProcurementMethodSelector::class)->options(except: $record->method)),
                    Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000),
                ])
                ->action(fn (PurchaseRequisition $record, array $data) => $this->perform($record, fn () => app(RequestMethodChange::class)->execute(auth()->user(), $record, $data), __('Usulan metode dikirim'))),
            Action::make('copy')->label(__('Salin PR'))->color('gray')->requiresConfirmation()
                ->visible(fn (): bool => Gate::allows('create', PurchaseRequisition::class))
                ->modalDescription(__('Isi PR disalin menjadi draft baru milik Anda. Lampiran dan tanggal dibutuhkan tidak ikut.'))
                ->action(function (PurchaseRequisition $record): void {
                    $copy = self::runInModal(fn () => app(CopyRequisition::class)->execute(auth()->user(), $record));
                    Notification::make()->success()->title(__('PR disalin'))->send();
                    $this->redirect(RequisitionResource::getUrl('edit', ['record' => $copy]));
                }),
            Action::make('closeRemainder')->label(__('Tutup sisa PR'))->color('gray')->authorize('closeRemainder')
                // Selama pengadaan masih berjalan dan belum ada yang dipesan, tidak ada sisa yang dapat ditutup.
                ->visible(fn (PurchaseRequisition $record): bool => $record->status === RequisitionStatus::PartiallyOrdered || ($record->status === RequisitionStatus::InSourcing && app(CloseRequisitionRemainder::class)->problems($record) === []))
                ->modalDescription(fn (PurchaseRequisition $record): string => $record->status === RequisitionStatus::PartiallyOrdered
                    ? __('Jumlah yang belum dipesan tidak dapat dipesan lagi, dan cadangan anggarannya dilepas. PO yang sudah disetujui tidak berubah.')
                    : __('Belum ada yang dipesan dari PR ini. PR akan dibatalkan dan seluruh cadangan anggarannya dilepas.'))
                ->schema([Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(500)])
                ->action(fn (PurchaseRequisition $record, array $data) => $this->perform($record, fn () => app(CloseRequisitionRemainder::class)->execute(auth()->user(), $record, $data['reason']), __('Sisa PR ditutup'))),
            Action::make('cancel')->label(__('Batalkan'))->color('danger')->authorize('cancel')
                ->modalDescription(fn (PurchaseRequisition $record): string => $record->status === RequisitionStatus::Approved ? __('Anggaran yang dicadangkan untuk PR ini akan dilepas.') : __('PR yang dibatalkan tidak dapat diaktifkan kembali.'))
                ->schema([Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(500)])
                ->action(fn (PurchaseRequisition $record, array $data) => $this->perform($record, fn () => app(CancelRequisition::class)->execute(auth()->user(), $record, $data['reason']), __('PR dibatalkan'))),
        ];
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        /** @var PurchaseRequisition $requisition */
        $requisition = $this->getRecord();

        return $requisition->approvalRequests()->where('status', ApprovalStatus::Pending)->first();
    }

    /** @param Closure(): mixed $callback */
    private function perform(PurchaseRequisition $requisition, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(RequisitionResource::getUrl('view', ['record' => $requisition]));
    }

    /** @param class-string<SourcingResource> $resource */
    private function sourceAction(string $name, SourcingType $type, string $resource): Action
    {
        return Action::make($name)->label(__('Buat :type', ['type' => $type->label()]))
            ->visible(fn (PurchaseRequisition $record): bool => Gate::allows('create', SourcingPackage::class) && app(SourcingAllocation::class)->availableItems($type)->where('requisition_id', $record->id)->exists())
            ->url(fn (PurchaseRequisition $record): string => $resource::getUrl('create', ['requisition' => $record->id]));
    }
}
