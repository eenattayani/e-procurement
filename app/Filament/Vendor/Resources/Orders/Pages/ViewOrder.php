<?php

namespace App\Filament\Vendor\Resources\Orders\Pages;

use App\Domain\Invoicing\InvoiceSources;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Concerns\RunsActions;
use App\Filament\Vendor\Resources\Invoices\InvoiceResource;
use App\Filament\Vendor\Resources\Orders\OrderResource;
use App\Filament\Vendor\VendorAccount;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    use RunsActions;

    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('acknowledge')->label(__('Konfirmasi PO'))->authorize('acknowledge')->visible(fn (PurchaseOrder $record): bool => $record->status === OrderStatus::Sent)
                ->modalDescription(__('Anda menyatakan sudah menerima PO ini dan sanggup memenuhinya.'))
                ->schema([Textarea::make('note')->label(__('Catatan (opsional)'))->maxLength(1000)])
                ->action(function (PurchaseOrder $record, array $data): void {
                    self::runInModal(fn () => app(AcknowledgePurchaseOrder::class)->execute(VendorAccount::current(), $record, $data['note'] ?? null));
                    Notification::make()->success()->title(__('PO dikonfirmasi'))->send();
                    $this->redirect(OrderResource::getUrl('view', ['record' => $record]));
                }),
            Action::make('invoice')->label(__('Buat invoice'))->visible(fn (PurchaseOrder $record): bool => in_array($record->status, [OrderStatus::PartiallyReceived, OrderStatus::Received], true) && app(InvoiceSources::class)->canBill($record))
                ->url(fn (PurchaseOrder $record): string => InvoiceResource::getUrl('create', ['order' => $record->id])),
            Action::make('pdf')->label(__('Unduh PDF'))->color('gray')->url(fn (PurchaseOrder $record): string => route('orders.pdf', ['order' => $record->id]))->openUrlInNewTab(),
        ];
    }
}
