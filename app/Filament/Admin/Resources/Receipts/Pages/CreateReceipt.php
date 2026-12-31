<?php

namespace App\Filament\Admin\Resources\Receipts\Pages;

use App\Domain\Approval\SegregationOfDuties;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Filament\Admin\Resources\Receipts\ReceiptForm;
use App\Filament\Admin\Resources\Receipts\ReceiptResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/** Dibuka dari halaman PO atau daftar penerimaan dengan parameter `order`. */
class CreateReceipt extends CreateRecord
{
    use RunsActions;

    protected static string $resource = ReceiptResource::class;

    protected static bool $canCreateAnother = false;

    #[Locked]
    public ?int $orderId = null;

    private ?PurchaseOrder $order = null;

    public function mount(?int $order = null): void
    {
        $this->orderId = $order ?? (request()->integer('order') ?: null);
        $problem = app(SegregationOfDuties::class)->receivingProblem(auth()->user(), $this->order());
        abort_if($problem !== null, 403, (string) $problem);

        parent::mount();
    }

    public function form(Schema $schema): Schema
    {
        return ReceiptForm::configure($schema, $this->order());
    }

    protected function fillForm(): void
    {
        $this->form->fill(ReceiptForm::defaults($this->order()));
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveReceipt::class)->execute(auth()->user(), ReceiptForm::data($data), $this->order()));
    }

    protected function getRedirectUrl(): string
    {
        return ReceiptResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function order(): PurchaseOrder
    {
        return $this->order ??= PurchaseOrder::query()->whereIn('status', [OrderStatus::Acknowledged, OrderStatus::PartiallyReceived])->findOrFail($this->orderId);
    }
}
