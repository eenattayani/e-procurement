<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Administration\Models\User;
use App\Domain\Reporting\DashboardMetrics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** Saringan dashboard berasal dari URL, sehingga nilainya diperiksa lagi di sini. */
trait ReadsDashboardFilters
{
    use InteractsWithPageFilters;

    protected function year(): int
    {
        $year = $this->pageFilters['year'] ?? null;

        return is_numeric($year) && (int) $year >= 2000 && (int) $year <= 2100 ? (int) $year : DashboardMetrics::currentYear();
    }

    protected function divisionId(): ?int
    {
        $division = $this->pageFilters['division'] ?? null;

        return is_numeric($division) && (int) $division > 0 ? (int) $division : null;
    }

    protected function viewer(): User
    {
        /** @var User */
        return auth()->user();
    }
}
