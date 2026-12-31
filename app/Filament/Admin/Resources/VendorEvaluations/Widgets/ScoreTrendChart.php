<?php

namespace App\Filament\Admin\Resources\VendorEvaluations\Widgets;

use App\Domain\Performance\Models\VendorEvaluation;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Filament\Shared\ChartStyle;
use App\Support\Money\Money;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

/** Delapan penilaian final terakhir dari satu vendor. */
class ScoreTrendChart extends ChartWidget
{
    #[Locked]
    public ?int $vendorId = null;

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return VendorEvaluationResource::canAccess();
    }

    public function getHeading(): string
    {
        return __('Tren nilai akhir');
    }

    public function getDescription(): string
    {
        return __('Penilaian yang sudah final.');
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $rows = $this->rows();

        return $rows->isEmpty() ? [] : [
            'labels' => $rows->map(fn (VendorEvaluation $row): string => $row->periodLabel())->all(),
            'datasets' => [ChartStyle::line(__('Nilai akhir'), $rows->map(fn (VendorEvaluation $row): string => Money::of((string) $row->total_score)->amount)->all())],
        ];
    }

    protected function getOptions(): array
    {
        return ChartStyle::options(legend: false, scale: ['min' => 0, 'max' => 100]);
    }

    public function getEmptyStateHeading(): string
    {
        return __('Belum ada penilaian final');
    }

    /** @return Collection<int, VendorEvaluation> */
    private function rows(): Collection
    {
        return VendorEvaluation::query()->scopes('final')->where('vendor_id', $this->vendorId)->orderByDesc('period_end')->limit(8)->get()->reverse()->values();
    }
}
