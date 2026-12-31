<?php

namespace App\Filament\Admin\Resources\PurchaseOrders\Pages;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\SegregationOfDuties;
use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\ClosePurchaseOrder;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SendPurchaseOrder;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Models\Receipt;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Admin\Resources\Receipts\ReceiptResource;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewPurchaseOrder extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->decisionActions(),
            Action::make('submit')->label(__('Ajukan'))->authorize('update')->requiresConfirmation()
                ->modalDescription(__('PO tidak dapat diubah setelah diajukan, kecuali penyetuju meminta revisi.'))
                ->action(fn (PurchaseOrder $record) => $this->perform($record, fn () => app(SubmitPurchaseOrder::class)->execute(auth()->user(), $record), __('PO diajukan'))),
            EditAction::make(),
            Action::make('send')->label(__('Kirim ke vendor'))->authorize('manage')->visible(fn (PurchaseOrder $record): bool => $record->status === OrderStatus::Approved)->requiresConfirmation()
                ->modalDescription(__('PO tampil di portal vendor, dan emailnya dikirim beserta PDF.'))
                ->action(fn (PurchaseOrder $record) => $this->perform($record, fn () => app(SendPurchaseOrder::class)->execute(auth()->user(), $record), __('PO dikirim'))),
            Action::make('receive')->label(__('Catat penerimaan'))
                ->visible(fn (PurchaseOrder $record): bool => in_array($record->status, [OrderStatus::Acknowledged, OrderStatus::PartiallyReceived], true) && Gate::allows('create', Receipt::class) && app(SegregationOfDuties::class)->receivingProblem(auth()->user(), $record) === null)
                ->url(fn (PurchaseOrder $record): string => ReceiptResource::getUrl('create', ['order' => $record->id])),
            Action::make('pdf')->label(fn (PurchaseOrder $record): string => in_array($record->status, [OrderStatus::Draft, OrderStatus::PendingApproval], true) ? __('Pratinjau PDF') : __('Unduh PDF'))->color('gray')
                ->url(fn (PurchaseOrder $record): string => route('orders.pdf', ['order' => $record->id]))->openUrlInNewTab(),
            Action::make('revise')->label(__('Revisi'))->color('warning')->authorize('manage')
                ->visible(fn (PurchaseOrder $record): bool => in_array($record->status, [OrderStatus::Approved, OrderStatus::Sent, OrderStatus::Acknowledged], true))
                ->modalDescription(__('Versi baru dibuka sebagai draft dan melewati persetujuan lagi. Komitmen anggaran versi ini dilepas dulu.'))
                ->schema([Textarea::make('reason')->label(__('Alasan revisi'))->required()->maxLength(1000)])
                ->action(fn (PurchaseOrder $record, array $data) => $this->perform($record, fn () => app(RevisePurchaseOrder::class)->execute(auth()->user(), $record, $data['reason']), __('Versi baru dibuka'))),
            Action::make('close')->label(__('Tutup PO'))->color('gray')->authorize('manage')->visible(fn (PurchaseOrder $record): bool => in_array($record->status, [OrderStatus::PartiallyReceived, OrderStatus::Received], true))
                ->modalDescription(__('PO tidak menerima pengiriman lagi. Sisa komitmen anggaran dilepas, dan jumlah yang belum dikirim tidak kembali ke PR.'))
                ->schema([Textarea::make('reason')->label(__('Alasan penutupan'))->required()->maxLength(1000)])
                ->action(fn (PurchaseOrder $record, array $data) => $this->perform($record, fn () => app(ClosePurchaseOrder::class)->execute(auth()->user(), $record, $data['reason']), __('PO ditutup'))),
            Action::make('cancel')->label(__('Batalkan'))->color('danger')->authorize('manage')
                ->visible(fn (PurchaseOrder $record): bool => in_array(OrderStatus::Cancelled, $record->status->allowedTransitions(), true))
                ->modalDescription(__('Seluruh jumlah kembali ke PR, dan komitmen anggarannya dilepas. PO yang dibatalkan tidak dapat diaktifkan lagi.'))
                ->schema([Textarea::make('reason')->label(__('Alasan pembatalan'))->required()->maxLength(1000)])
                ->action(fn (PurchaseOrder $record, array $data) => $this->perform($record, fn () => app(CancelPurchaseOrder::class)->execute(auth()->user(), $record, $data['reason']), __('PO dibatalkan'))),
        ];
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        /** @var PurchaseOrder $order */
        $order = $this->getRecord();

        return $order->approvalRequests()->where('status', ApprovalStatus::Pending)->first();
    }

    /** @param Closure(): mixed $callback */
    private function perform(PurchaseOrder $order, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(PurchaseOrderResource::getUrl('view', ['record' => $order]));
    }
}
