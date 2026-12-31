<?php

namespace App\Filament\Admin\Resources\Receipts;

use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Enums\ReceiptType;
use App\Domain\Receiving\Models\Receipt;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Baris item mengikuti PO. Memilih termin menggantikan isian jumlah. */
final class ReceiptForm
{
    public static function configure(Schema $schema, PurchaseOrder $order): Schema
    {
        $terms = self::terms($order);

        return $schema->columns(1)->components([
            Hidden::make('lock_version'),
            Section::make(__('Penerimaan'))->columns(2)->schema([
                TextEntry::make('order')->label(__('PO'))->state("{$order->number} - {$order->vendor?->name}"),
                Select::make('contract_term_id')->label(__('Termin kontrak'))->options($terms)->placeholder(__('Tidak per termin'))->live()->visible($terms !== [])
                    ->helperText(__('Pilih untuk progres jasa. Jumlahnya dihitung dari persentase termin.')),
                Select::make('type')->label(__('Jenis'))->options(ReceiptType::options())->required()->visible(fn (Get $get): bool => blank($get('contract_term_id'))),
                DatePicker::make('received_at')->label(__('Tanggal terima'))->required()->maxDate(now(app(Settings::class)->timezone())->toDateString()),
                TextInput::make('delivery_note_number')->label(__('Nomor surat jalan'))->maxLength(100),
                Textarea::make('note')->label(__('Catatan'))->rows(2)->maxLength(5000)->columnSpanFull(),
            ]),
            Section::make(__('Jumlah yang datang'))->description(__('Isi 0 untuk item yang tidak datang. Kondisinya dicatat saat pemeriksaan.'))->visible(fn (Get $get): bool => blank($get('contract_term_id')))
                ->schema($order->items()->with('unit')->get()->toBase()->map(fn (PurchaseOrderItem $item): Grid => Grid::make(['default' => 1, 'md' => 3])->statePath("lines.{$item->id}")->schema([
                    TextEntry::make('description')->label(__('Uraian'))->state($item->description)->columnSpan(['md' => 2]),
                    TextInput::make('quantity')->label(__('Jumlah (:unit)', ['unit' => $item->unit?->name]))->validationAttribute(__('Jumlah'))->required()->inputMode('decimal')->maxLength(20)->rule('regex:/^\d+([.,]\d{1,4})?$/')
                        ->dehydrateStateUsing(fn (?string $state): string => str_replace(',', '.', (string) $state))
                        ->helperText(__('Dipesan :ordered, sisa :remaining', ['ordered' => Quantity::format($item->quantity), 'remaining' => Quantity::format(Quantity::subtract($item->quantity, $item->received_quantity))])),
                ]))->all()),
        ]);
    }

    /** @return array<string, mixed> */
    public static function defaults(PurchaseOrder $order): array
    {
        return [
            'type' => ReceiptType::Goods->value, 'received_at' => now(app(Settings::class)->timezone())->toDateString(),
            'lines' => $order->items()->get()->toBase()->mapWithKeys(fn (PurchaseOrderItem $item): array => [$item->id => ['quantity' => Quantity::format(Quantity::subtract($item->quantity, $item->received_quantity))]])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function fill(Receipt $receipt): array
    {
        $items = $receipt->items()->get()->keyBy('po_item_id');

        return [
            ...$receipt->only(['contract_term_id', 'delivery_note_number', 'note', 'lock_version']), 'type' => $receipt->type->value, 'received_at' => $receipt->received_at->toDateString(),
            'lines' => PurchaseOrderItem::query()->where('purchase_order_id', $receipt->purchase_order_id)->pluck('id')->mapWithKeys(fn (int $id): array => [$id => ['quantity' => Quantity::format($items->get($id)->quantity_received ?? '0')]])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function data(array $data): array
    {
        $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];

        // Kunci baris tetap ID itemnya, sehingga pesan galat Action jatuh ke isian yang tepat.
        return ['type' => ReceiptType::Service, ...$data, 'lines' => array_combine(array_keys($lines), array_map(fn (int $id, array $row): array => ['id' => $id, ...$row], array_keys($lines), $lines))];
    }

    /** @return array<int, string> Termin yang belum diterima pada PO ini */
    private static function terms(PurchaseOrder $order): array
    {
        if ($order->contract === null || ! app(Modules::class)->isEnabled(Module::Contract)) {
            return [];
        }

        $used = $order->receipts()->whereNotIn('status', [ReceiptStatus::Cancelled, ReceiptStatus::Draft])->pluck('contract_term_id')->filter()->all();

        return $order->contract->terms()->whereNotIn('id', $used)->get()->toBase()->mapWithKeys(fn ($term): array => [$term->id => "{$term->sequence}. {$term->name} (".Quantity::format($term->percentage).'%)'])->all();
    }
}
