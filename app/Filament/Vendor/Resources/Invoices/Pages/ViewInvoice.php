<?php

namespace App\Filament\Vendor\Resources\Invoices\Pages;

use App\Domain\Invoicing\Actions\DiscardInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoice;
use App\Domain\Invoicing\Models\Invoice;
use App\Filament\Concerns\RunsActions;
use App\Filament\Vendor\Resources\Invoices\InvoiceResource;
use App\Filament\Vendor\VendorAccount;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    use RunsActions;

    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submit')->label(__('Ajukan'))->authorize('update')->requiresConfirmation()->modalDescription(__('Invoice tidak dapat diubah setelah diajukan, kecuali dikembalikan untuk diperbaiki.'))
                ->action(function (Invoice $record): void {
                    self::runInModal(fn () => app(SubmitInvoice::class)->execute(VendorAccount::current(), $record));
                    Notification::make()->success()->title(__('Invoice diajukan'))->send();
                    $this->redirect(InvoiceResource::getUrl('view', ['record' => $record]));
                }),
            EditAction::make(),
            Action::make('discard')->label(__('Hapus draft'))->color('danger')->authorize('update')->visible(fn (Invoice $record): bool => $record->number === null)->requiresConfirmation()
                ->modalDescription(__('Draft dan berkasnya dihapus permanen.'))
                ->action(function (Invoice $record): void {
                    self::runInModal(fn () => app(DiscardInvoice::class)->execute(VendorAccount::current(), $record));
                    Notification::make()->success()->title(__('Draft dihapus'))->send();
                    $this->redirect(InvoiceResource::getUrl());
                }),
        ];
    }
}
