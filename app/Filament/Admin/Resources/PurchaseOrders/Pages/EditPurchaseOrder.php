<?php

namespace App\Filament\Admin\Resources\PurchaseOrders\Pages;

use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Admin\Resources\PurchaseOrders\OrderForm;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class EditPurchaseOrder extends EditRecord
{
    use RunsActions;

    protected static string $resource = PurchaseOrderResource::class;

    public function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema, $this->order());
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return OrderForm::fill($this->order());
    }

    /** @param PurchaseOrder $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SavePurchaseOrder::class)->execute(auth()->user(), OrderForm::data($data), $record));
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function order(): PurchaseOrder
    {
        /** @var PurchaseOrder */
        return $this->getRecord();
    }
}
