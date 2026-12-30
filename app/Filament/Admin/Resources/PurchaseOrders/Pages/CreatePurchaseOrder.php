<?php

namespace App\Filament\Admin\Resources\PurchaseOrders\Pages;

use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\Resources\PurchaseOrders\OrderForm;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/** Dibuka dari halaman RFQ (`award`) atau PR pembelian langsung (`requisition`). */
class CreatePurchaseOrder extends CreateRecord
{
    use RunsActions;

    protected static string $resource = PurchaseOrderResource::class;

    protected static bool $canCreateAnother = false;

    #[Locked]
    public ?int $awardId = null;

    #[Locked]
    public ?int $requisitionId = null;

    private Award|PurchaseRequisition|null $source = null;

    public function mount(?int $award = null, ?int $requisition = null): void
    {
        $this->awardId = $award ?? (request()->integer('award') ?: null);
        $this->requisitionId = $requisition ?? (request()->integer('requisition') ?: null);
        $this->source();

        parent::mount();
    }

    public function getSubheading(): string
    {
        $source = $this->source();

        return $source instanceof Award ? __('Dari pemenang :number.', ['number' => $source->package?->number]) : __('Pembelian langsung dari :number.', ['number' => $source->number]);
    }

    public function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema, $this->source());
    }

    protected function fillForm(): void
    {
        $this->form->fill(OrderForm::defaults($this->source()));
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SavePurchaseOrder::class)->execute(auth()->user(), OrderForm::data($data), $this->source()));
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function source(): Award|PurchaseRequisition
    {
        return $this->source ??= $this->awardId !== null
            ? Award::query()->where('status', AwardStatus::Approved)->findOrFail($this->awardId)
            : PurchaseRequisition::query()->where('method', ProcurementMethod::Direct)->findOrFail($this->requisitionId);
    }
}
