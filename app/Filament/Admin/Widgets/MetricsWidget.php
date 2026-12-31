<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Reporting\DashboardMetrics;
use App\Domain\Reporting\Metric;
use App\Filament\Admin\Reports\ReportLink;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MetricsWidget extends StatsOverviewWidget
{
    use ReadsDashboardFilters;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        return array_map(
            fn (Metric $metric): Stat => Stat::make($metric->label, $metric->display())->description($metric->hint)->url(ReportLink::metric($metric)),
            app(DashboardMetrics::class)->cards($this->viewer(), $this->year(), $this->divisionId()),
        );
    }
}
