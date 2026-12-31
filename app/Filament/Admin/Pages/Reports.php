<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportRegistry;
use App\Filament\Admin\NavigationGroup;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/** Daftar laporan yang boleh dilihat pengguna ini. */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Reports;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'reports';

    protected string $view = 'filament.reports.index';

    public static function canAccess(): bool
    {
        return app(ReportRegistry::class)->visibleTo(auth()->user()) !== [];
    }

    public static function getNavigationLabel(): string
    {
        return __('Semua laporan');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Laporan');
    }

    /** @return array{reports: list<Report>} */
    protected function getViewData(): array
    {
        return ['reports' => app(ReportRegistry::class)->visibleTo(auth()->user())];
    }
}
