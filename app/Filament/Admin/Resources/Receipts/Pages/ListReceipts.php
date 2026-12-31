<?php

namespace App\Filament\Admin\Resources\Receipts\Pages;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Models\Receipt;
use App\Filament\Admin\Resources\Receipts\ReceiptResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListReceipts extends ListRecords
{
    protected static string $resource = ReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')->label(__('Catat penerimaan'))->authorize('create', Receipt::class)->modalSubmitActionLabel(__('Lanjut'))
                ->schema([
                    Select::make('order')->label(__('PO'))->required()->searchable()->options(fn (): array => $this->orders())
                        ->getSearchResultsUsing(fn (string $search): array => $this->orders($search))
                        ->helperText(__('Hanya PO yang sudah dikonfirmasi vendor dan belum diterima penuh. PO yang Anda buat sendiri tidak ditampilkan.')),
                ])
                ->action(fn (array $data) => $this->redirect(ReceiptResource::getUrl('create', ['order' => $data['order']]))),
        ];
    }

    /** @return array<int, string> */
    private function orders(string $search = ''): array
    {
        return PurchaseOrder::query()->with('vendor')->whereIn('status', [OrderStatus::Acknowledged, OrderStatus::PartiallyReceived])->where('created_by', '!=', auth()->id())
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match->whereLike('number', "%{$search}%")->orWhereRelation('vendor', 'name', 'like', "%{$search}%")))
            ->orderBy('delivery_at')->limit(50)->get()->toBase()->mapWithKeys(fn (PurchaseOrder $order): array => [$order->id => "{$order->number} - {$order->vendor?->name}"])->all();
    }
}
