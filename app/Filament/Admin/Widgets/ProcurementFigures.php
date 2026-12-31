<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Reporting\DashboardMetrics;
use App\Support\Money\Money;
use Filament\Widgets\Widget;

/** Tabel angka di balik grafik, dengan tautan ke daftar sumbernya. */
class ProcurementFigures extends Widget
{
    use ReadsDashboardFilters;

    protected string $view = 'filament.dashboard.figures';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $metrics = app(DashboardMetrics::class);

        return [
            'tables' => array_filter([
                __('Per bulan, :year', ['year' => $this->year()]) => $metrics->series($this->viewer(), $this->year(), $this->divisionId()),
                __('Per tahun') => $metrics->series($this->viewer(), $this->year(), $this->divisionId(), yearly: true),
            ]),
            'format' => fn (string $value): string => Money::of($value)->format(),
        ];
    }
}
