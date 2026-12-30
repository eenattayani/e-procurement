<?php

namespace App\Filament\Admin\Resources\Sourcing;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Enums\EvaluationMethod;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingAllocation;
use App\Domain\Sourcing\VendorInvitation;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

final class PackageForm
{
    public static function configure(Schema $schema): Schema
    {
        $package = $schema->getRecord();
        $package = $package instanceof SourcingPackage ? $package : null;
        $settings = app(Settings::class);
        $isWeighted = fn (Get $get): bool => self::value($get('evaluation_method')) === EvaluationMethod::Weighted->value;

        return $schema->columns(1)->components([
            Hidden::make('lock_version'),
            Section::make(__('Paket'))->columns(2)->schema([
                TextInput::make('title')->label(__('Judul'))->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('description')->label(__('Keterangan untuk vendor'))->rows(3)->maxLength(10000)->columnSpanFull()
                    ->helperText(__('Terlihat oleh semua peserta. Dokumen pendukung ditambahkan setelah draft disimpan.')),
                Select::make('pr_item_ids')->label(__('Item PR'))->multiple()->required()->searchable()->live()->columnSpanFull()
                    ->options(fn (): array => self::items($package))
                    ->default(fn (): array => self::preselected())
                    ->helperText(__('Hanya item dari PR yang disetujui dan belum masuk paket lain. Seluruh sisa jumlahnya ikut, dan barang katalog yang sama digabung.')),
                DateTimePicker::make('submission_deadline')->label(__('Batas waktu penawaran'))->seconds(false)
                    ->helperText(__('Zona waktu :timezone. Wajib diisi sebelum dipublikasikan.', ['timezone' => $settings->timezone()])),
                Select::make('award_mode')->label(__('Penetapan pemenang'))->options(AwardMode::options())->default(AwardMode::Package->value)->required()->selectablePlaceholder(false)
                    ->helperText(__('Per item mengizinkan vendor menawar sebagian item, dan pemenangnya dapat berbeda.')),
            ]),
            Section::make(__('Vendor'))->schema([
                Select::make('vendor_ids')->label(__('Vendor diundang'))->multiple()->searchable()
                    ->options(fn (Get $get): array => self::vendors((array) $get('pr_item_ids'), (array) $get('vendor_ids')))
                    ->helperText(__('Hanya vendor aktif dengan dokumen berlaku dan bidang usaha yang sesuai item. Minimal :min vendor saat dipublikasikan.', ['min' => $settings->integer('sourcing.min_invited_vendors')])),
            ]),
            Section::make(__('Evaluasi'))->columns(2)->description(__('Bobot dan kriteria terkunci setelah RFQ dipublikasikan.'))->schema([
                Select::make('evaluation_method')->label(__('Metode evaluasi'))->options(EvaluationMethod::options())->default(EvaluationMethod::Weighted->value)->required()->live()->selectablePlaceholder(false),
                TextInput::make('technical_weight')->label(__('Bobot teknis (%)'))->inputMode('decimal')->required()->live(onBlur: true)->visible($isWeighted)
                    ->default((string) $settings->integer('evaluation.technical_weight'))->dehydrateStateUsing(self::decimal(...))
                    ->helperText(fn (Get $get): string => __('Bobot harga :weight%.', ['weight' => self::remainder($get('technical_weight'))])),
                TextInput::make('technical_minimum')->label(__('Nilai teknis minimum'))->inputMode('decimal')->required()
                    ->default((string) $settings->integer('evaluation.technical_minimum'))->dehydrateStateUsing(self::decimal(...))->helperText(__('Peserta di bawah nilai ini gugur.')),
                Select::make('evaluator_ids')->label(__('Evaluator'))->multiple()->searchable()->options(fn (): array => self::evaluators())
                    ->helperText(__('Setiap evaluator menyatakan bebas konflik kepentingan sebelum menilai.')),
                Repeater::make('administrative_criteria')->label(__('Kriteria administrasi (lulus atau gugur)'))->columnSpanFull()->defaultItems(1)->maxItems(30)->addActionLabel(__('Tambah kriteria'))
                    ->table([TableColumn::make(__('Kriteria'))])->schema([TextInput::make('name')->label(__('Kriteria'))->required()->maxLength(255)]),
                Repeater::make('technical_criteria')->label(__('Kriteria teknis (nilai 0 sampai 100)'))->columnSpanFull()->defaultItems(1)->maxItems(30)->addActionLabel(__('Tambah kriteria'))
                    ->table([TableColumn::make(__('Kriteria')), TableColumn::make(__('Bobot (%)'))->width('9rem')])
                    ->schema([
                        TextInput::make('name')->label(__('Kriteria'))->required()->maxLength(255),
                        TextInput::make('weight')->label(__('Bobot'))->inputMode('decimal')->required()->dehydrateStateUsing(self::decimal(...)),
                    ])
                    ->belowContent(__('Total bobot harus 100%. Boleh dikosongkan pada metode harga terendah.')),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(SourcingPackage $package, array $data): array
    {
        $criteria = $package->criteria()->get();
        $stage = fn (CriterionStage $stage) => $criteria->where('stage', $stage)->values();

        return [
            ...$data,
            'technical_weight' => Quantity::trim($package->technical_weight), 'technical_minimum' => Quantity::trim($package->technical_minimum),
            'pr_item_ids' => $package->sources()->pluck('pr_item_id')->all(), 'vendor_ids' => $package->participants()->pluck('vendor_id')->all(), 'evaluator_ids' => $package->members()->pluck('user_id')->all(),
            'administrative_criteria' => $stage(CriterionStage::Administrative)->map(fn (EvaluationCriterion $criterion): array => ['name' => $criterion->name])->all(),
            'technical_criteria' => $stage(CriterionStage::Technical)->map(fn (EvaluationCriterion $criterion): array => ['name' => $criterion->name, 'weight' => Quantity::trim((string) $criterion->weight)])->all(),
        ];
    }

    /** @return array<int, string> */
    public static function evaluators(): array
    {
        return User::query()->permission(Permission::EvaluationScore->value)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Input Indonesia memakai koma sebagai tanda desimal. */
    public static function decimal(?string $state): ?string
    {
        return blank($state) ? null : str_replace(',', '.', trim((string) $state));
    }

    /** @return array<int, string> */
    private static function items(?SourcingPackage $package): array
    {
        $own = $package === null ? [] : $package->sources()->pluck('pr_item_id')->all();
        $available = app(SourcingAllocation::class)->availableItems();

        return PurchaseRequisitionItem::query()->with(['requisition.division', 'unit', 'category'])
            ->where(fn (Builder $query) => $query->whereIn('id', $available->select('id'))->orWhereIn('id', $own))
            ->orderBy('requisition_id')->orderBy('sequence')->limit(500)->get()->toBase()
            ->mapWithKeys(fn (PurchaseRequisitionItem $item): array => [$item->id => implode(' - ', [
                $item->requisition?->number, $item->description, Quantity::format(in_array($item->id, $own, true) ? $item->quantity : Quantity::subtract($item->quantity, $item->sourced_quantity)).' '.$item->unit?->name,
                $item->category?->name, $item->requisition?->division?->name,
            ])])->all();
    }

    /** @return list<int> Semua item PR saat formulir dibuka dari halaman PR */
    private static function preselected(): array
    {
        $requisition = request()->integer('requisition');

        return $requisition === 0 ? [] : array_values(array_map(intval(...), app(SourcingAllocation::class)->availableItems()->where('requisition_id', $requisition)->pluck('id')->all()));
    }

    /**
     * @param  array<mixed>  $prItemIds
     * @param  array<mixed>  $selected
     * @return array<int, string>
     */
    private static function vendors(array $prItemIds, array $selected): array
    {
        $categories = array_values(array_map(intval(...), PurchaseRequisitionItem::query()->whereKey($prItemIds)->distinct()->pluck('category_id')->all()));

        return ($categories === [] ? Vendor::query()->whereKey($selected) : app(VendorInvitation::class)->candidates($categories))
            ->orderByDesc('is_avl')->orderBy('name')->get(['id', 'name', 'is_avl'])->toBase()
            ->mapWithKeys(fn (Vendor $vendor): array => [$vendor->id => $vendor->name.($vendor->is_avl ? ' (AVL)' : '')])->all();
    }

    private static function remainder(mixed $weight): string
    {
        $weight = self::decimal(is_scalar($weight) ? (string) $weight : null);

        return is_numeric($weight) && bccomp($weight, '0', 2) >= 0 && bccomp($weight, '100', 2) <= 0 ? Quantity::format(bcsub('100', $weight, 2)) : '-';
    }

    private static function value(mixed $state): mixed
    {
        return $state instanceof \BackedEnum ? $state->value : $state;
    }
}
