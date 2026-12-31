<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Approval\ApprovalInbox;
use App\Domain\Reporting\DashboardMetrics;
use App\Domain\Reporting\Metric;
use App\Filament\Admin\Reports\ReportLink;
use App\Filament\Admin\Resources\Approvals\ApprovalResource;
use Filament\Widgets\Widget;

/** Antrean persetujuan dan pekerjaan yang menunggu peran ini. Tidak mengikuti saringan tahun. */
class TasksWidget extends Widget
{
    use ReadsDashboardFilters;

    protected string $view = 'filament.dashboard.tasks';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** @return array{tasks: list<array{label: string, count: string, url: string}>} */
    protected function getViewData(): array
    {
        $user = $this->viewer();
        $approvals = app(ApprovalInbox::class)->pendingFor($user)->count();

        return ['tasks' => [
            ...($approvals === 0 ? [] : [['label' => __('Menunggu persetujuan saya'), 'count' => (string) $approvals, 'url' => ApprovalResource::getUrl('index')]]),
            ...array_map(fn (Metric $metric): array => ['label' => $metric->label, 'count' => $metric->display(), 'url' => ReportLink::metric($metric)], app(DashboardMetrics::class)->tasks($user)),
        ]];
    }
}
