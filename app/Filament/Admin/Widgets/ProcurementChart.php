<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Reporting\DashboardMetrics;
use App\Filament\Shared\ChartStyle;
use App\Support\Money\Money;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/** Angka persisnya ada di ProcurementFigures. */
class ProcurementChart extends ChartWidget
{
    use ReadsDashboardFilters;

    /** Urutan tetap agar warna sebuah seri tidak berubah saat seri lain tidak tampil. */
    private const array SLOTS = ['requisitions' => 1, 'orders' => 0];

    protected ?string $maxHeight = '300px';

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    public ?string $filter = 'monthly';

    public function getHeading(): string
    {
        return $this->filter === 'yearly' ? __('Nilai pengadaan per tahun') : __('Nilai pengadaan per bulan, :year', ['year' => $this->year()]);
    }

    public function getDescription(): string
    {
        return __('Dalam juta rupiah, termasuk pajak, menurut tanggal dokumen dibuat.');
    }

    protected function getFilters(): array
    {
        return ['monthly' => __('Bulanan'), 'yearly' => __('Tahunan')];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $series = app(DashboardMetrics::class)->series($this->viewer(), $this->year(), $this->divisionId(), $this->filter === 'yearly');

        return $series === [] ? [] : [
            'labels' => array_column($series[0]['rows'], 'label'),
            'datasets' => array_map(fn (array $row): array => ChartStyle::bar($row['label'], array_map(fn (string $value): string => Money::of($value)->portion('1', '1000000')->amount, array_column($row['rows'], 'value')), self::SLOTS[$row['key']]), $series),
        ];
    }

    protected function getOptions(): array|RawJs
    {
        return ChartStyle::options();
    }

    public function getEmptyStateHeading(): string
    {
        return __('Peran Anda tidak memiliki grafik pengadaan');
    }
}
