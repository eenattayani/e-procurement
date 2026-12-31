<?php

namespace App\Filament\Admin\Resources\VendorEvaluations;

use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Enums\Grade;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Performance\Models\VendorEvaluationScore;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\VendorEvaluations\Pages\EditVendorEvaluation;
use App\Filament\Admin\Resources\VendorEvaluations\Pages\ListVendorEvaluations;
use App\Filament\Admin\Resources\VendorEvaluations\Pages\ViewVendorEvaluation;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use App\Filament\Shared\Display;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use App\Support\Money\Quantity;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class VendorEvaluationResource extends Resource
{
    use BelongsToModule;

    protected static ?string $model = VendorEvaluation::class;

    protected static ?string $slug = 'vendor-evaluations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Vendors;

    protected static ?int $navigationSort = 5;

    protected static bool $isGloballySearchable = false;

    public static function getModule(): Module
    {
        return Module::VendorPerformance;
    }

    public static function getModelLabel(): string
    {
        return __('penilaian kinerja');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kinerja vendor');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Nilai'))->description(__('Skala 0 sampai 100. Nilai yang berbeda dari usulan sistem harus disertai alasan.'))->schema([
                Repeater::make('scores')->label(__('Nilai'))->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)->columns(['default' => 1, 'md' => 4])
                    ->itemLabel(fn (array $state): string => (string) ($state['name'] ?? ''))
                    ->schema([
                        Hidden::make('id'), Hidden::make('name'), Hidden::make('suggestion'), Hidden::make('basis'),
                        Placeholder::make('info')->label(__('Usulan sistem'))->columnSpan(['md' => 1])
                            ->content(fn (Get $get): string => trim(($get('suggestion') ?? __('Tidak ada')).'. '.$get('basis'))),
                        TextInput::make('score')->label(__('Nilai'))->inputMode('decimal')->rules(['nullable', 'numeric', 'decimal:0,2', 'between:0,100']),
                        Textarea::make('note')->label(__('Alasan atau catatan'))->rows(2)->maxLength(1000)->columnSpan(['md' => 2]),
                    ]),
            ]),
            Section::make(__('Rekomendasi'))->schema([
                Textarea::make('recommendation')->label(__('Catatan penilai'))->rows(3)->maxLength(2000)->helperText(__('Melengkapi saran sistem menurut grade.')),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        /** @var VendorEvaluation $evaluation */
        $evaluation = $schema->getRecord();
        $previous = $evaluation->previousFinal();

        return $schema->columns(1)->components([
            Section::make(__('Scorecard'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('vendor.name')->label(__('Vendor'))->color('primary')
                    ->url(VendorResource::canView($evaluation->vendor) ? VendorResource::getUrl('view', ['record' => $evaluation->vendor_id]) : null),
                TextEntry::make('period')->label(__('Periode'))->state($evaluation->periodLabel())
                    ->helperText($evaluation->period_start->format('d/m/Y').' - '.$evaluation->period_end->format('d/m/Y')),
                Display::badgeEntry('status'),
                TextEntry::make('assessor.name')->label(__('Penilai')),
                TextEntry::make('total_score')->label(__('Nilai akhir'))->size('lg')->weight('bold')->placeholder(__('Belum lengkap'))->formatStateUsing(fn (string $state): string => Quantity::score($state)),
                Display::badgeEntry('grade', __('Grade'))->placeholder('-'),
                TextEntry::make('trend')->label(__('Dibanding penilaian sebelumnya'))->state(self::change($evaluation->total_score, $previous?->total_score))
                    ->helperText($previous === null ? null : "{$previous->periodLabel()}: ".Quantity::score((string) $previous->total_score)),
                TextEntry::make('finalized_at')->label(__('Final sejak'))->dateTime('d/m/Y H:i')->placeholder('-'),
                TextEntry::make('advice')->label(__('Rekomendasi sistem'))->state($evaluation->grade?->recommendation())->placeholder('-')->columnSpanFull(),
                TextEntry::make('recommendation')->label(__('Catatan penilai'))->placeholder('-')->columnSpanFull(),
            ]),
            Section::make(__('Rincian nilai'))->schema([
                RepeatableEntry::make('scores')->label(__('Rincian nilai'))->hiddenLabel()
                    ->table([TableColumn::make(__('Kriteria')), TableColumn::make(__('Bobot')), TableColumn::make(__('Usulan sistem')), TableColumn::make(__('Nilai')), TableColumn::make(__('Nilai x bobot')), TableColumn::make(__('Dasar dan alasan'))])
                    ->schema([
                        TextEntry::make('name')->label(__('Kriteria')),
                        TextEntry::make('weight')->label(__('Bobot'))->formatStateUsing(fn (string $state): string => Quantity::format($state).'%'),
                        TextEntry::make('suggested_score')->label(__('Usulan sistem'))->placeholder('-')->formatStateUsing(fn (string $state): string => Quantity::score($state)),
                        TextEntry::make('score')->label(__('Nilai'))->placeholder(__('Belum dinilai'))->weight('bold')->formatStateUsing(fn (string $state): string => Quantity::score($state)),
                        TextEntry::make('weighted')->label(__('Nilai x bobot'))->placeholder('-')->state(fn (VendorEvaluationScore $record): ?string => $record->weighted() === null ? null : Quantity::score($record->weighted())),
                        TextEntry::make('reason')->label(__('Dasar dan alasan'))->placeholder('-')->state(fn (VendorEvaluationScore $record): string => trim("{$record->suggestion_basis} {$record->note}")),
                    ]),
            ]),
            ApprovalSections::steps($evaluation)->collapsible(),
            ApprovalSections::timeline($evaluation, ['evaluation', 'approval'])->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['vendor', 'assessor']))
            ->defaultSort('period_start', 'desc')
            ->columns([
                TextColumn::make('vendor.name')->label(__('Vendor'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('period_start')->label(__('Periode'))->sortable()->formatStateUsing(fn (VendorEvaluation $record): string => $record->periodLabel()),
                TextColumn::make('total_score')->label(__('Nilai akhir'))->alignEnd()->sortable()->placeholder(__('Belum lengkap'))->formatStateUsing(fn (string $state): string => Quantity::score($state)),
                Display::badgeColumn('grade', __('Grade'))->placeholder('-'),
                Display::badgeColumn('status'),
                TextColumn::make('assessor.name')->label(__('Penilai')),
            ])
            ->filters([
                SelectFilter::make('period')->label(__('Periode'))->options(fn (): array => self::periodOptions()),
                SelectFilter::make('grade')->label(__('Grade'))->multiple()->options(Grade::options()),
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(EvaluationStatus::options()),
                SelectFilter::make('vendor')->label(__('Vendor'))->relationship('vendor', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()->label(__('Nilai'))])
            ->emptyStateHeading(__('Belum ada penilaian'))
            ->emptyStateDescription(__('Buat penilaian setelah periodenya berakhir. Kualitas dan ketepatan waktu diusulkan dari data penerimaan.'));
    }

    /** Selisih bertanda dalam teks, bukan hanya warna. */
    public static function change(?string $score, ?string $previous): string
    {
        if ($score === null || $previous === null) {
            return __('Belum ada pembanding');
        }

        $difference = Quantity::subtract($score, $previous);

        return match (Quantity::compare($difference, '0')) {
            1 => __('Naik :points poin', ['points' => Quantity::score($difference)]),
            -1 => __('Turun :points poin', ['points' => Quantity::score(ltrim($difference, '-'))]),
            default => __('Tetap'),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendorEvaluations::route('/'),
            'view' => ViewVendorEvaluation::route('/{record}'),
            'edit' => EditVendorEvaluation::route('/{record}/edit'),
        ];
    }

    /** @return array<string, string> */
    private static function periodOptions(): array
    {
        return VendorEvaluation::query()->select(['period', 'period_start'])->distinct()->orderByDesc('period_start')->pluck('period')
            ->mapWithKeys(fn (string $period): array => [$period => EvaluationPeriod::parse($period)->label()])->all();
    }
}
