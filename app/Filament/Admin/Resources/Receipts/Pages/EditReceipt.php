<?php

namespace App\Filament\Admin\Resources\Receipts\Pages;

use App\Domain\Receiving\Actions\SaveReceipt;
use App\Domain\Receiving\Models\Receipt;
use App\Filament\Admin\Resources\Receipts\ReceiptForm;
use App\Filament\Admin\Resources\Receipts\ReceiptResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class EditReceipt extends EditRecord
{
    use RunsActions;

    protected static string $resource = ReceiptResource::class;

    public function form(Schema $schema): Schema
    {
        return ReceiptForm::configure($schema, $this->receipt()->purchaseOrder()->firstOrFail());
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ReceiptForm::fill($this->receipt());
    }

    /** @param Receipt $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveReceipt::class)->execute(auth()->user(), ReceiptForm::data($data), $record));
    }

    protected function getRedirectUrl(): string
    {
        return ReceiptResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function receipt(): Receipt
    {
        /** @var Receipt */
        return $this->getRecord();
    }
}
