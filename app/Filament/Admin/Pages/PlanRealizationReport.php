<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Administration\Models\Division;
use App\Domain\Master\Models\Category;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanRealization;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Reports\ExportActions;
use App\Filament\Admin\Resources\Budgets\BudgetResource;
use App\Filament\Shared\Display;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class PlanRealizationReport extends Page implements HasTable
{
    use BelongsToModule {
        canAccess as private moduleAllowsAccess;
    }
    use InteractsWithTable;

    /** @var array<string, list<array<string, string>>> Tabelnya membaca data ini beberapa kali dalam satu tampilan */
    private array $months = [];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Budgeting;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'plan-realization';

    public static function getModule(): Module
    {
        return Module::Planning;
    }

    public static function canAccess(): bool
    {
        return self::moduleAllowsAccess() && Gate::allows('viewAny', ProcurementPlan::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Rencana dan realisasi');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Rencana dan realisasi');
    }

    public function getSubheading(): string
    {
        return __('Selisih dihitung dari PR yang sudah disetujui. Nilai PR, PO, dan invoice sudah termasuk pajak.');
    }

    /** @return list<ActionGroup> */
    protected function getHeaderActions(): array
    {
        return [ExportActions::make('plan-realization', function (): array {
            $year = $this->getTableFilterState('fiscal_year')['value'] ?? self::currentYear();

            return ['from' => "{$year}-01-01", 'to' => "{$year}-12-31", 'division' => $this->getTableFilterState('division_id')['value'] ?? null, 'category' => $this->getTableFilterState('category_id')['value'] ?? null];
        })];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
            Section::make(__('Per bulan'))->collapsible()->description(__('Mengikuti saringan tahun, divisi, dan kategori di atas. PR masuk ke bulan tanggal dibutuhkannya.'))->schema([
                RepeatableEntry::make('monthly')->label(__('Per bulan'))->hiddenLabel()->state(fn (): array => $this->monthly())
                    ->table([
                        TableColumn::make(__('Bulan')), TableColumn::make(__('Rencana')), TableColumn::make(__('PR sesuai rencana')),
                        TableColumn::make(__('PR di luar rencana')), TableColumn::make(__('PO disetujui')), TableColumn::make(__('Invoice disetujui')), TableColumn::make(__('Selisih')),
                    ])
                    ->schema([
                        TextEntry::make('month')->label(__('Bulan')), TextEntry::make('planned')->label(__('Rencana')), TextEntry::make('approved')->label(__('PR sesuai rencana')), TextEntry::make('unplanned')->label(__('PR di luar rencana')), TextEntry::make('ordered')->label(__('PO disetujui')), TextEntry::make('realized')->label(__('Invoice disetujui')), TextEntry::make('difference')->label(__('Selisih')),
                    ]),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Per item'))
            ->query(fn (): Builder => app(PlanRealization::class)->items(auth()->user())->withApprovedTotal()->withOrderedTotal()->with(['plan.division', 'category']))
            ->defaultSort('planned_month')
            ->columns([
                TextColumn::make('planned_month')->label(__('Bulan'))->sortable()->formatStateUsing(fn (int $state): string => ProcurementPlanItem::months()[$state]),
                TextColumn::make('name')->label(__('Uraian'))->searchable()->wrap()->description(fn (ProcurementPlanItem $record): string => (string) $record->plan?->number),
                TextColumn::make('plan.division.name')->label(__('Divisi')),
                TextColumn::make('category.name')->label(__('Kategori')),
                Display::moneyColumn('estimated_amount', __('Rencana'))->sortable(),
                TextColumn::make('approved_total')->label(__('PR disetujui'))->alignEnd()->sortable()
                    ->state(fn (ProcurementPlanItem $record): string => $record->approvedTotal()->format()),
                TextColumn::make('ordered_total')->label(__('PO disetujui'))->alignEnd()->sortable()
                    ->state(fn (ProcurementPlanItem $record): string => $record->orderedTotal()->format()),
                TextColumn::make('remaining')->label(__('Selisih'))->alignEnd()
                    ->state(fn (ProcurementPlanItem $record): string => $record->remaining()->format())
                    ->color(fn (ProcurementPlanItem $record): ?string => $record->remaining()->isNegative() ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('fiscal_year')->label(__('Tahun'))->options(BudgetResource::years())->default(self::currentYear())->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data): Builder => $query->whereRelation('plan', 'fiscal_year', (int) ($data['value'] ?? self::currentYear()))),
                SelectFilter::make('division_id')->label(__('Divisi'))->searchable()
                    ->options(fn (): array => Division::query()->whereIn('id', ProcurementPlan::divisionsVisibleTo(auth()->user()))->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, mixed $id) => $q->whereRelation('plan', 'division_id', (int) $id))),
                SelectFilter::make('category_id')->label(__('Kategori'))->relationship('category', 'name')->searchable()->preload()
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, mixed $id) => $q->whereIn('category_id', Category::withDescendants((int) $id)))),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->emptyStateHeading(__('Belum ada rencana yang berlaku'))
            ->emptyStateDescription(__('Pilih tahun lain atau tunggu rencana disetujui.'));
    }

    /** @return list<array<string, string>> */
    private function monthly(): array
    {
        $filter = fn (string $name): ?int => ($this->getTableFilterState($name)['value'] ?? null) === null ? null : (int) $this->getTableFilterState($name)['value'];

        $selected = [$filter('fiscal_year') ?? self::currentYear(), $filter('division_id') ?: null, $filter('category_id') ?: null];

        return $this->months[json_encode($selected)] ??= array_map(
            fn (array $row): array => ['month' => $row['month'], 'planned' => $row['planned']->format(), 'approved' => $row['approved']->format(), 'unplanned' => $row['unplanned']->format(), 'ordered' => $row['ordered']->format(), 'realized' => $row['realized']->format(), 'difference' => $row['difference']->format()],
            app(PlanRealization::class)->monthly(auth()->user(), ...$selected),
        );
    }

    private static function currentYear(): int
    {
        return now(app(Settings::class)->timezone())->year;
    }
}
