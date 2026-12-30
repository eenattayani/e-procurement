<?php

namespace App\Filament\Admin\Resources\Requisitions;

use App\Domain\Master\Models\Item;
use App\Domain\Requisition\Enums\RequisitionPriority;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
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
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

final class RequisitionForm
{
    public static function configure(Schema $schema): Schema
    {
        $requisition = $schema->getRecord();
        $requisition = $requisition instanceof PurchaseRequisition ? $requisition : null;
        $choices = new RequisitionChoices(
            $requisition === null ? auth()->user()?->division_id : $requisition->division_id,
            $requisition === null ? [] : array_values(array_map(intval(...), $requisition->items()->whereNotNull('plan_item_id')->pluck('plan_item_id')->all())),
        );
        $customFields = CustomFieldForm::components(CustomFieldEntity::PurchaseRequisition);

        return $schema->columns(1)->components([
            Hidden::make('lock_version'),
            Section::make(__('Permintaan'))->columns(2)->schema([
                TextInput::make('title')->label(__('Judul'))->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('purpose')->label(__('Tujuan'))->rows(2)->maxLength(5000)->columnSpanFull(),
                Select::make('priority')->label(__('Prioritas'))->options(RequisitionPriority::options())->default(RequisitionPriority::Normal->value)->required(),
                DatePicker::make('needed_at')->label(__('Tanggal dibutuhkan'))->live()
                    ->minDate($requisition === null ? now(app(Settings::class)->timezone())->toDateString() : null)
                    ->helperText(__('Menentukan tahun anggaran. Wajib diisi sebelum diajukan.')),
                Select::make('tax_id')->label(__('Pajak'))->options(fn (): array => $choices->taxes())->placeholder(__('Tanpa pajak'))
                    ->helperText(__('Berlaku untuk semua item. Anggaran dan persetujuan memakai nilai termasuk pajak.')),
            ]),
            Section::make(__('Item'))->schema([
                self::items($choices),
                TextEntry::make('subtotal')->label(__('Total sebelum pajak'))->weight('bold')->state(fn (Get $get): string => self::subtotal((array) $get('items'))->format()),
            ]),
            ...(! self::isPlanning() ? [] : [
                Section::make(__('Di luar rencana'))->schema([
                    Textarea::make('unplanned_reason')->label(__('Alasan di luar rencana'))->rows(2)->maxLength(2000)
                        ->helperText(__('Wajib bila ada item yang tidak merujuk rencana.')),
                ]),
            ]),
            ...($customFields === [] ? [] : [Section::make(__('Informasi tambahan'))->columns(2)->schema($customFields)]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(PurchaseRequisition $requisition, array $data): array
    {
        return [
            ...$data,
            'items' => $requisition->items()->get()->map(fn (PurchaseRequisitionItem $item): array => [
                ...$item->only(['id', 'plan_item_id', 'item_id', 'category_id', 'description', 'specification', 'unit_id', 'budget_id', 'estimated_price']),
                'quantity' => Quantity::trim($item->quantity),
            ])->all(),
            'custom_fields' => $requisition->customFields(),
        ];
    }

    private static function items(RequisitionChoices $choices): Repeater
    {
        return Repeater::make('items')->label(__('Item'))->hiddenLabel()->defaultItems(1)->maxItems(200)->columns(['default' => 1, 'md' => 6])
            ->addActionLabel(__('Tambah item'))->collapsible()->cloneable()->reorderableWithButtons()
            ->itemLabel(fn (array $state): string => filled($state['description'] ?? null) ? (string) $state['description'] : __('Item baru'))
            ->schema([
                Hidden::make('id'),
                Select::make('plan_item_id')->label(__('Item rencana'))->searchable()->live()->visible(self::isPlanning())->columnSpan(['md' => 3])
                    ->options(fn (): array => $choices->planItemOptions())->placeholder(__('Di luar rencana'))
                    ->helperText(function (Get $get) use ($choices): ?string {
                        $item = $choices->planItem($get('plan_item_id'));

                        return $item === null ? null : __('Rencana :planned, PR disetujui :approved, sisa :remaining.', [
                            'planned' => Money::of($item->estimated_amount)->format(), 'approved' => $item->approvedTotal()->format(), 'remaining' => $item->remaining()->format(),
                        ]).($item->budget_id === null ? ' '.__('Belum dialokasikan Finance.') : '');
                    })
                    ->afterStateUpdated(function (Get $get, Set $set, mixed $state) use ($choices): void {
                        $item = $choices->planItem($state);

                        if ($item !== null) {
                            $set('category_id', $item->category_id);
                            $set('budget_id', $item->budget_id);
                            $set('item_id', null);
                            $set('description', filled($get('description')) ? $get('description') : $item->name);
                        }
                    }),
                Select::make('item_id')->label(__('Barang atau jasa dari katalog'))->searchable()->live()->columnSpan(['md' => 3])->placeholder(__('Tulis sendiri'))
                    ->getSearchResultsUsing(fn (string $search): array => $choices->searchCatalog($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => $choices->catalogLabel($value))
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        $item = blank($state) ? null : Item::query()->where('is_active', true)->find($state);

                        if ($item !== null) {
                            $set('category_id', $item->category_id);
                            $set('unit_id', $item->unit_id);
                            $set('description', $item->name);
                            $set('specification', $item->specification);
                            $set('estimated_price', MoneyInput::display($item->reference_price));
                        }
                    }),
                TextInput::make('description')->label(__('Uraian'))->required()->maxLength(255)->live(onBlur: true)->columnSpan(['md' => 3]),
                Select::make('category_id')->label(__('Kategori'))->required()->searchable()->live()->options(fn (): array => $choices->categories())->columnSpan(['md' => 3]),
                Textarea::make('specification')->label(__('Spesifikasi'))->rows(2)->maxLength(5000)->columnSpanFull(),
                TextInput::make('quantity')->label(__('Jumlah'))->required()->inputMode('decimal')->maxLength(20)->live(onBlur: true)->columnSpan(['md' => 1])
                    ->rule('regex:/^\d+([.,]\d{1,4})?$/')->dehydrateStateUsing(fn (?string $state): string => str_replace(',', '.', (string) $state)),
                Select::make('unit_id')->label(__('Satuan'))->required()->searchable()->options(fn (): array => $choices->units())->columnSpan(['md' => 2]),
                MoneyInput::make('estimated_price')->label(__('Perkiraan harga satuan'))->required()->live(onBlur: true)->columnSpan(['md' => 3])->helperText(__('Sebelum pajak.')),
                Select::make('budget_id')->label(__('Anggaran'))->searchable()->live()->columnSpanFull()
                    ->options(fn (Get $get): array => $choices->budgetOptions($get('category_id'), $get('../../needed_at')))
                    ->helperText(function (Get $get) use ($choices): string {
                        $budget = $choices->budget($get('budget_id'));

                        return $budget === null ? __('Wajib dipilih sebelum diajukan.') : __('Sisa anggaran :available dari alokasi :allocated.', [
                            'available' => $budget->available()->format(), 'allocated' => Money::of($budget->allocated)->format(),
                        ]);
                    }),
            ]);
    }

    /** @param array<mixed> $items Isian yang belum tentu sah */
    private static function subtotal(array $items): Money
    {
        return array_reduce($items, function (Money $sum, mixed $item): Money {
            $price = MoneyInput::parse($item['estimated_price'] ?? null);
            $quantity = str_replace(',', '.', (string) ($item['quantity'] ?? ''));
            $isValid = preg_match('/^\d{1,14}(\.\d{1,2})?$/', (string) $price) === 1 && preg_match('/^\d{1,11}(\.\d{1,4})?$/', $quantity) === 1
                && strlen((string) $price) + strlen($quantity) <= 18;

            return $isValid ? $sum->add(Money::of((string) $price)->multiply($quantity)) : $sum;
        }, Money::zero());
    }

    private static function isPlanning(): bool
    {
        return app(Modules::class)->isEnabled(Module::Planning);
    }
}
