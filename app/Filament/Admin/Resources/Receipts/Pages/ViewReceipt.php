<?php

namespace App\Filament\Admin\Resources\Receipts\Pages;

use App\Domain\Approval\SegregationOfDuties;
use App\Domain\Receiving\Actions\CancelReceipt;
use App\Domain\Receiving\Actions\InspectReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\ReopenReceipt;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Filament\Admin\Resources\Receipts\ReceiptResource;
use App\Filament\Concerns\RunsActions;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;

class ViewReceipt extends ViewRecord
{
    use RunsActions;

    protected static string $resource = ReceiptResource::class;

    private ?bool $mayRecord = null;

    protected function getHeaderActions(): array
    {
        $is = fn (ReceiptStatus ...$statuses): Closure => fn (Receipt $record): bool => in_array($record->status, $statuses, true) && $this->mayRecord($record);
        $quantity = fn (string $name): TextInput => TextInput::make($name)->required()->inputMode('decimal')->maxLength(20)->rule('regex:/^\d+([.,]\d{1,4})?$/')->dehydrateStateUsing(fn (?string $state): string => str_replace(',', '.', (string) $state));

        return [
            Action::make('inspect')->label(__('Catat pemeriksaan'))->authorize('manage')->visible($is(ReceiptStatus::Draft))
                ->modalDescription(__('Selisih antara yang datang dan yang diterima baik dihitung sebagai ditolak.'))
                ->schema(fn (Receipt $record): array => $record->items()->with('orderItem.unit')->get()->toBase()->map(fn (ReceiptItem $item): Grid => Grid::make(['default' => 1, 'md' => 3])->statePath("items.{$item->id}")->schema([
                    TextEntry::make('description')->label(__('Uraian'))->state($item->orderItem?->description)->helperText(__('Datang :quantity :unit', ['quantity' => Quantity::format($item->quantity_received), 'unit' => $item->orderItem?->unit?->name])),
                    $quantity('accepted')->label(__('Diterima baik'))->default(Quantity::format($item->quantity_accepted)),
                    TextInput::make('nonconformity')->label(__('Ketidaksesuaian'))->maxLength(1000)->helperText(__('Wajib bila ada yang ditolak.')),
                ]))->all())
                ->action(fn (Receipt $record, array $data) => $this->perform($record, fn () => app(InspectReceipt::class)->execute(auth()->user(), $record, $data), __('Hasil pemeriksaan disimpan'))),
            EditAction::make()->visible($is(ReceiptStatus::Draft)),
            Action::make('post')->label(__('Sahkan'))->authorize('manage')->visible($is(ReceiptStatus::Inspected))->requiresConfirmation()
                ->modalDescription(__('Jumlah diterima pada PO bertambah, BAST dibuat, dan vendor diberi tahu.'))
                ->action(fn (Receipt $record) => $this->perform($record, fn () => app(PostReceipt::class)->execute(auth()->user(), $record), __('Penerimaan disahkan'))),
            Action::make('reopen')->label(__('Ulangi pemeriksaan'))->color('gray')->authorize('manage')->visible($is(ReceiptStatus::Inspected))->requiresConfirmation()
                ->modalDescription(__('Hasil pemeriksaan dihapus dan penerimaan kembali ke draft.'))
                ->action(fn (Receipt $record) => $this->perform($record, fn () => app(ReopenReceipt::class)->execute(auth()->user(), $record), __('Penerimaan kembali ke draft'))),
            Action::make('minutes')->label(__('Unduh BAST'))->color('gray')->visible(fn (Receipt $record): bool => $record->minutes() !== null)->url(fn (Receipt $record): ?string => $record->minutes()?->url())->openUrlInNewTab(),
            Action::make('return')->label(__('Catat retur'))->color('warning')->authorize('manage')->visible(fn (Receipt $record): bool => $record->contract_term_id === null && $is(ReceiptStatus::Posted)($record))
                ->modalDescription(__('Jumlah yang dapat ditagih berkurang, dan vendor dapat mengirim penggantinya.'))
                ->schema([
                    Select::make('item_id')->label(__('Item'))->required()->options(fn (Receipt $record): array => $record->items()->with('orderItem')->get()->toBase()->filter(fn (ReceiptItem $item): bool => Quantity::compare($item->kept(), '0') > 0)
                        ->mapWithKeys(fn (ReceiptItem $item): array => [$item->id => $item->orderItem?->description.' ('.Quantity::format($item->kept()).')'])->all()),
                    $quantity('quantity')->label(__('Jumlah')), DatePicker::make('returned_at')->label(__('Tanggal retur'))->required()->default(now(app(Settings::class)->timezone())->toDateString()),
                    Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000),
                ])
                ->action(fn (Receipt $record, array $data) => $this->perform($record, fn () => app(ReturnReceivedItem::class)->execute(auth()->user(), $record->items()->findOrFail($data['item_id']), $data), __('Retur dicatat'))),
            Action::make('cancel')->label(__('Batalkan'))->color('danger')->authorize('manage')->visible($is(ReceiptStatus::Draft, ReceiptStatus::Inspected, ReceiptStatus::Posted))
                ->modalDescription(__('Penerimaan yang sudah disahkan hanya dapat dibatalkan selama belum ditagih.'))
                ->schema([Textarea::make('reason')->label(__('Alasan pembatalan'))->required()->maxLength(1000)])
                ->action(fn (Receipt $record, array $data) => $this->perform($record, fn () => app(CancelReceipt::class)->execute(auth()->user(), $record, $data['reason']), __('Penerimaan dibatalkan'))),
        ];
    }

    private function mayRecord(Receipt $receipt): bool
    {
        return $this->mayRecord ??= app(SegregationOfDuties::class)->receivingProblem(auth()->user(), $receipt->purchaseOrder()->firstOrFail()) === null;
    }

    /** @param Closure(): mixed $callback */
    private function perform(Receipt $receipt, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(ReceiptResource::getUrl('view', ['record' => $receipt]));
    }
}
