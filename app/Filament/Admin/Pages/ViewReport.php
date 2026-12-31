<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Reporting\DashboardMetrics;
use App\Domain\Reporting\Enums\ColumnTotal;
use App\Domain\Reporting\Enums\ColumnType;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Reporting\ReportRegistry;
use App\Filament\Admin\Reports\ExportActions;
use App\Filament\Admin\Reports\ReportLink;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Satu layar untuk semua laporan. Saringannya tersimpan di URL agar tautan dari dashboard membuka angka yang sama.
 *
 * @property-read Schema $filterForm
 */
class ViewReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'reports/{report}';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public string $report = '';

    /** @var array<string, mixed>|null */
    #[Url(as: 'filter')]
    public ?array $filters = [];

    /** Hak per laporan diperiksa di mount() dan di setiap query. */
    public static function canAccess(): bool
    {
        return Reports::canAccess();
    }

    public function mount(string $report): void
    {
        $this->report = $report;
        $definition = app(ReportRegistry::class)->find($report);
        abort_if($definition === null || ! $definition->isListed(), 404);
        abort_unless($definition->canView($this->user()), 403);

        if (($this->filters ?? []) === []) {
            $this->filters = ReportFilter::forYear(DashboardMetrics::currentYear())->toArray();
        }

        $this->filterForm->fill($this->filter()->toArray());
    }

    public function getTitle(): string|Htmlable
    {
        return $this->definition()->label();
    }

    public function getSubheading(): string
    {
        return $this->definition()->description();
    }

    /** @return array<string> */
    public function getBreadcrumbs(): array
    {
        return [Reports::getUrl() => __('Laporan'), $this->definition()->label()];
    }

    /** @return list<ActionGroup> */
    protected function getHeaderActions(): array
    {
        return [ExportActions::make($this->report, fn (): array => $this->filter()->toArray())];
    }

    public function filterForm(Schema $schema): Schema
    {
        $report = $this->definition();
        $has = fn (string $name): bool => in_array($name, $report->filters(), true);

        return $schema->statePath('filters')->live()->columns(['default' => 1, 'sm' => 2, 'lg' => 5])->components([
            DatePicker::make('from')->label(__('Dari tanggal'))->visible($has('period')),
            DatePicker::make('to')->label(__('Sampai tanggal'))->visible($has('period')),
            Select::make('division')->label(__('Divisi'))->placeholder(__('Semua divisi'))->searchable()->visible($has('division'))
                ->options(fn (): array => $report->divisions($this->user())->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('category')->label(__('Kategori'))->placeholder(__('Semua kategori'))->searchable()->visible($has('category'))
                ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('segment')->label(__('Kelompok'))->placeholder(__('Semua'))->options($report->segments($this->user()))->searchable()->visible($report->segments($this->user()) !== []),
        ]);
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    public function content(Schema $schema): Schema
    {
        $filter = $this->filter();
        $totals = $this->definition()->totals($this->user(), $filter);
        $columns = array_filter($this->definition()->columns($this->user(), $filter), fn (ReportColumn $column): bool => $column->total !== null);

        return $schema->components([
            Section::make(__('Saringan'))->compact()->schema([EmbeddedSchema::make('filterForm')]),
            Section::make(__('Ringkasan'))->compact()->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('row_total')->label(__('Jumlah baris'))->state(number_format($totals['rows'], 0, ',', '.'))->weight('bold'),
                ...array_map(fn (ReportColumn $column): TextEntry => TextEntry::make("total_{$column->key}")
                    ->label($column->total === ColumnTotal::Average ? __('Rata-rata :label', ['label' => mb_strtolower($column->label)]) : $column->label)
                    ->state($column->format($totals['columns'][$column->key]))->placeholder('-')->weight('bold'), array_values($columns)),
            ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $columns = $this->definition()->columns($this->user(), $this->filter());

        return $table
            ->query(fn (): Builder => $this->definition()->query($this->user(), $this->filter()))
            ->columns(array_map($this->column(...), $columns, array_keys($columns)))
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(__('Tidak ada data'))
            ->emptyStateDescription(__('Ubah periode atau saringan lain.'));
    }

    private function column(ReportColumn $column, int $index): TextColumn
    {
        $cell = TextColumn::make($column->key)->label($column->label)->placeholder('-')->state(fn (Model $record): ?string => $column->display($record));

        // Urutan bawaan laporan diganti, bukan ditambah, agar kolom pilihan pengguna yang menentukan.
        if ($column->type->isNumeric() || $column->type === ColumnType::Date) {
            $cell->sortable(query: fn (Builder $query, string $direction): Builder => $query->reorder()->orderBy($column->key, $direction === 'desc' ? 'desc' : 'asc'));
        }

        return match (true) {
            $index === 0 => $cell->color('primary')->url(fn (Model $record): ?string => ReportLink::document($record)),
            $column->type->isNumeric() => $cell->alignEnd(),
            $column->type === ColumnType::Status => $cell->badge()->color(function (Model $record) use ($column): string {
                $status = $column->raw($record);

                return is_object($status) ? $status->color() : 'gray';
            }),
            in_array($column->key, ['title', 'name', 'vendor', 'winners'], true) => $cell->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
            default => $cell,
        };
    }

    private function filter(): ReportFilter
    {
        return ReportFilter::fromArray($this->filters ?? []);
    }

    private function definition(): Report
    {
        return app(ReportRegistry::class)->find($this->report) ?? abort(404);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
