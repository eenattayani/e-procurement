<?php

namespace App\Filament\Vendor\Resources\Invoices\Pages;

use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Models\Invoice;
use App\Filament\Concerns\RunsActions;
use App\Filament\Vendor\Resources\Invoices\InvoiceForm;
use App\Filament\Vendor\Resources\Invoices\InvoiceResource;
use App\Filament\Vendor\VendorAccount;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class EditInvoice extends EditRecord
{
    use RunsActions;

    protected static string $resource = InvoiceResource::class;

    public function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema, $this->invoice()->purchaseOrder()->firstOrFail(), $this->invoice());
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return InvoiceForm::fill($this->invoice());
    }

    /** @param Invoice $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveInvoice::class)->execute(VendorAccount::current(), InvoiceForm::data($data), $record));
    }

    protected function getRedirectUrl(): string
    {
        return InvoiceResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function invoice(): Invoice
    {
        /** @var Invoice */
        return $this->getRecord();
    }
}
