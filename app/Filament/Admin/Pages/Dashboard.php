<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Division;
use App\Domain\Budget\Models\Budget;
use App\Domain\Reporting\DashboardMetrics;
use App\Filament\Admin\Widgets\DocumentStatusWidget;
use App\Filament\Admin\Widgets\MetricsWidget;
use App\Filament\Admin\Widgets\ProcurementChart;
use App\Filament\Admin\Widgets\ProcurementFigures;
use App\Filament\Admin\Widgets\TasksWidget;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Isinya mengikuti izin peran (M01). Setiap angka membuka laporan dengan saringan yang sama. */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function filtersForm(Schema $schema): Schema
    {
        $current = DashboardMetrics::currentYear();
        $first = min($current - 4, (int) (Budget::query()->min('fiscal_year') ?? $current));
        $years = range($current + 1, $first);

        return $schema->components([
            Section::make()->compact()->columnSpanFull()->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                Select::make('year')->label(__('Tahun'))->options(array_combine($years, array_map(strval(...), $years)))->default($current)->selectablePlaceholder(false),
                Select::make('division')->label(__('Divisi'))->placeholder(__('Semua divisi'))->searchable()->visible(self::choosesDivision())
                    ->options(fn (): array => Division::query()->orderBy('name')->pluck('name', 'id')->all()),
            ]),
        ]);
    }

    public function getWidgets(): array
    {
        return [TasksWidget::class, MetricsWidget::class, ProcurementChart::class, ProcurementFigures::class, DocumentStatusWidget::class];
    }

    /** Yang hanya melihat divisinya sendiri tidak perlu memilih. */
    private static function choosesDivision(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can(Permission::RequisitionsViewAll->value) || $user->can(Permission::OrdersView->value) || $user->can(Permission::BudgetsViewAll->value));
    }
}
