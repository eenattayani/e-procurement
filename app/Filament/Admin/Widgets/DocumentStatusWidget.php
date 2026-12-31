<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Reporting\DashboardMetrics;
use Filament\Widgets\Widget;

class DocumentStatusWidget extends Widget
{
    use ReadsDashboardFilters;

    protected string $view = 'filament.dashboard.document-statuses';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        return ['groups' => app(DashboardMetrics::class)->documentStatuses($this->viewer(), $this->year(), $this->divisionId())];
    }
}
