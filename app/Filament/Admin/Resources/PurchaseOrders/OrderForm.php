<?php

namespace App\Filament\Admin\Resources\PurchaseOrders;

use App\Domain\Contract\ContractCeiling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Ordering\OrderQuantities;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Shared\Fields\MoneyInput;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldForm;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Money;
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
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * Baris item mengikuti sumber PO dan tidak dapat ditambah sendiri.
 *
 * @phpstan-type SourceLine array{id: int, description: string, specification: string|null, unit: string, remaining: string, unit_price: string, discount: string}
 */
final class OrderForm
{
    public static function configure(Schema $schema, PurchaseOrder|Award|PurchaseRequisition $target): Schema
    {
        $order = $target instanceof PurchaseOrder ? $target : null;
        $source = $order === null ? $target : ($order->award ?? $order->requisition);
        $isDirect = $source instanceof PurchaseRequisition;
        $customFields = CustomFieldForm::components(CustomFieldEntity::PurchaseOrder);

        return $schema->columns(1)->components([
            Hidden::make('lock_version'),
            Section::make(__('Pesanan'))->columns(2)->schema([
                $isDirect
                    ? Select::make('vendor_id')->label(__('Vendor'))->required()->options(self::quotedVendors($source))->disabled($order !== null && $order->version > 1)
                        ->helperText(__('Hanya vendor yang penawarannya sudah dicatat di halaman PR.'))
                    : TextEntry::make('vendor')->label(__('Vendor'))->state($source?->vendor?->name),
                Select::make('contract_id')->label(__('Kontrak'))->placeholder(__('Tanpa kontrak'))->visible(app(Modules::class)->isEnabled(Module::Contract))
                    ->options(fn (): array => self::contracts($source, $order))->helperText(__('Total PO tidak boleh melebihi sisa nilai kontrak. Vendornya harus sama.')),
                Select::make('payment_term_id')->label(__('Syarat bayar'))->options(PaymentTerm::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                DatePicker::make('delivery_at')->label(__('Jadwal kirim')),
                Textarea::make('delivery_address')->label(__('Alamat pengiriman'))->rows(2)->maxLength(500),
                Select::make('tax_id')->label(__('Pajak'))->options(self::taxes(TaxKind::Addition))->placeholder(__('Tanpa pajak')),
                Select::make('withholding_tax_id')->label(__('PPh'))->options(self::taxes(TaxKind::Withholding))->placeholder(__('Tanpa PPh'))
                    ->helperText(__('Dicatat untuk pembayaran dan tidak mengubah total PO.')),
                Textarea::make('note')->label(__('Catatan untuk vendor'))->rows(2)->maxLength(5000)->columnSpanFull(),
            ]),
            Section::make(__('Item'))->description(__('Isi 0 untuk item yang tidak dipesan sekarang. Total dan pajak dihitung saat disimpan.'))
                ->schema(array_map(fn (array $line): Grid => self::line($line, $isDirect), self::lines($source, $order))),
            ...($customFields === [] ? [] : [Section::make(__('Informasi tambahan'))->columns(2)->schema($customFields)]),
        ]);
    }

    /** @return array<string, mixed> Isian awal PO baru: seluruh sisa dengan harga dari sumbernya */
    public static function defaults(Award|PurchaseRequisition $source): array
    {
        $lines = [];

        foreach (self::lines($source, null) as $line) {
            $lines[$line['id']] = ['quantity' => Quantity::format($line['remaining']), 'unit_price' => $line['unit_price'], 'discount' => '0'];
        }

        $contracts = $source instanceof Award ? self::contracts($source, null) : [];

        return ['lines' => $lines, 'contract_id' => count($contracts) === 1 ? array_key_first($contracts) : null];
    }

    /** @return array<string, mixed> */
    public static function fill(PurchaseOrder $order): array
    {
        $items = $order->items()->with('allocations')->get();
        $taxes = $order->taxes()->get();
        $lines = [];

        foreach (self::lines($order->award ?? $order->requisition, $order) as $line) {
            $item = $items->first(fn (PurchaseOrderItem $item): bool => $order->award_id !== null ? $item->award_item_id === $line['id'] : $item->allocations->contains('pr_item_id', $line['id']));
            $lines[$line['id']] = ['quantity' => Quantity::format($item->quantity ?? '0'), 'unit_price' => $item->unit_price ?? $line['unit_price'], 'discount' => $item->discount ?? '0'];
        }

        return [
            ...$order->only(['vendor_id', 'payment_term_id', 'delivery_address', 'note', 'lock_version', 'contract_id']), 'delivery_at' => $order->delivery_at?->toDateString(),
            'tax_id' => $taxes->first(fn (DocumentTax $tax): bool => $tax->kind === TaxKind::Addition)?->tax_id,
            'withholding_tax_id' => $taxes->first(fn (DocumentTax $tax): bool => $tax->kind === TaxKind::Withholding)?->tax_id,
            'lines' => $lines, 'custom_fields' => $order->customFields(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function data(array $data): array
    {
        $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];

        // Kunci baris tetap ID sumbernya, sehingga pesan galat Action jatuh ke isian yang tepat.
        return [...$data, 'lines' => array_map(fn (int $id, array $row): array => ['id' => $id, ...$row], array_keys($lines), $lines)];
    }

    /** @param SourceLine $line */
    private static function line(array $line, bool $isDirect): Grid
    {
        return Grid::make(['default' => 1, 'md' => 6])->statePath("lines.{$line['id']}")->schema([
            TextEntry::make('description')->label(__('Uraian'))->state($line['description'])->helperText($line['specification'])->columnSpan(['md' => $isDirect ? 2 : 3]),
            TextInput::make('quantity')->label(__('Jumlah (:unit)', ['unit' => $line['unit']]))->validationAttribute(__('Jumlah'))->required()->inputMode('decimal')->maxLength(20)->rule('regex:/^\d+([.,]\d{1,4})?$/')
                ->dehydrateStateUsing(fn (?string $state): string => str_replace(',', '.', (string) $state))->helperText(__('Sisa :remaining', ['remaining' => Quantity::format($line['remaining'])])),
            ...($isDirect ? [
                MoneyInput::make('unit_price')->label(__('Harga satuan'))->columnSpan(['md' => 2]),
                MoneyInput::make('discount')->label(__('Diskon')),
            ] : [
                TextEntry::make('approved_price')->label(__('Harga satuan disetujui'))->state(Money::of($line['unit_price'])->format())->columnSpan(['md' => 2])
                    ->helperText(Money::of($line['discount'])->compare(Money::zero()) > 0 ? __('Diskon item :amount, dibagi sebanding jumlah.', ['amount' => Money::of($line['discount'])->format()]) : null),
            ]),
        ]);
    }

    /** @return list<SourceLine> Hanya item yang masih bersisa atau sudah ada di PO ini */
    private static function lines(Award|PurchaseRequisition|null $source, ?PurchaseOrder $order): array
    {
        $quantities = app(OrderQuantities::class);
        $lines = [];

        if ($source instanceof Award) {
            foreach ($source->items()->with('item.unit')->get() as $item) {
                $lines[] = [
                    'id' => $item->id, 'description' => (string) $item->item?->description, 'specification' => $item->item?->specification, 'unit' => (string) $item->item?->unit?->name,
                    'remaining' => $quantities->awardedTotal($item, $order?->id), 'unit_price' => $item->unit_price, 'discount' => $item->discount,
                ];
            }
        } elseif ($source !== null) {
            foreach ($source->items()->with('unit')->get() as $item) {
                $lines[] = [
                    'id' => $item->id, 'description' => $item->description, 'specification' => $item->specification, 'unit' => (string) $item->unit?->name,
                    'remaining' => $quantities->direct($item, $order?->id), 'unit_price' => $item->estimated_price, 'discount' => '0',
                ];
            }
        }

        return array_values(array_filter($lines, fn (array $line): bool => Quantity::compare($line['remaining'], '0') > 0));
    }

    /** @return array<int, string> Kontrak aktif yang dapat menaungi PO ini */
    private static function contracts(Award|PurchaseRequisition|null $source, ?PurchaseOrder $order): array
    {
        $vendors = match (true) {
            $source instanceof Award => [$source->vendor_id],
            $source instanceof PurchaseRequisition => $source->directQuotes()->pluck('vendor_id')->all(),
            default => [],
        };

        return Contract::query()->with('vendor')->whereIn('vendor_id', $vendors)
            ->where(fn (Builder $query) => $query->where(fn (Builder $active) => $active->where('status', ContractStatus::Active)->where('ends_at', '>=', Contract::today()))->when($order?->contract_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
            ->where(fn (Builder $query) => $query->whereNull('award_id')->when($source instanceof Award, fn (Builder $q) => $q->orWhere('award_id', $source?->getKey())))
            ->orderBy('id')->get()->toBase()
            ->mapWithKeys(fn (Contract $contract): array => [$contract->id => __(':number - :vendor, sisa :remaining', [
                'number' => $contract->number, 'vendor' => $contract->vendor?->name, 'remaining' => app(ContractCeiling::class)->remaining($contract, $order?->id)->format(),
            ])])->all();
    }

    /** @return array<int, string> */
    private static function quotedVendors(PurchaseRequisition $requisition): array
    {
        return $requisition->directQuotes()->with('vendor')->orderBy('amount')->get()->toBase()
            ->mapWithKeys(fn (DirectQuote $quote): array => [$quote->vendor_id => $quote->vendor?->name.' ('.Money::of($quote->amount)->format().')'])->all();
    }

    /** @return array<int, string> */
    private static function taxes(TaxKind $kind): array
    {
        return Tax::query()->where('kind', $kind)->where(fn (Builder $query) => $query->scopes(['validOn' => [now(app(Settings::class)->timezone())->toDateString()]]))->orderBy('name')->pluck('name', 'id')->all();
    }
}
