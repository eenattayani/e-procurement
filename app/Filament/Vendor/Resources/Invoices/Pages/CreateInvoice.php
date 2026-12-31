<?php

namespace App\Filament\Vendor\Resources\Invoices\Pages;

use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Concerns\RunsActions;
use App\Filament\Vendor\Resources\Invoices\InvoiceForm;
use App\Filament\Vendor\Resources\Invoices\InvoiceResource;
use App\Filament\Vendor\VendorAccount;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/** Dibuka dari halaman PO dengan parameter `order`. */
class CreateInvoice extends CreateRecord
{
    use RunsActions;

    protected static string $resource = InvoiceResource::class;

    protected static bool $canCreateAnother = false;

    #[Locked]
    public ?int $orderId = null;

    private ?PurchaseOrder $order = null;

    public function mount(?int $order = null): void
    {
        $this->orderId = $order ?? (request()->integer('order') ?: null);
        $this->order();

        parent::mount();
    }

    public function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema, $this->order());
    }

    protected function fillForm(): void
    {
        $this->form->fill(InvoiceForm::defaults($this->order()));
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveInvoice::class)->execute(VendorAccount::current(), InvoiceForm::data($data), $this->order()));
    }

    protected function getRedirectUrl(): string
    {
        return InvoiceResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function order(): PurchaseOrder
    {
        return $this->order ??= PurchaseOrder::query()->scopes(['forVendor' => [VendorAccount::current()]])->whereIn('status', [OrderStatus::PartiallyReceived, OrderStatus::Received])->findOrFail($this->orderId);
    }
}
