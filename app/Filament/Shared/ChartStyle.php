<?php

namespace App\Filament\Shared;

/** Gaya yang sama untuk semua grafik. Warna seri tetap menurut urutannya dan sudah diperiksa untuk buta warna. */
final class ChartStyle
{
    public const array SERIES = ['#257de0', '#f47230', '#00b894'];

    /**
     * @param  list<string|int>  $values
     * @return array<string, mixed>
     */
    public static function bar(string $label, array $values, int $slot = 0): array
    {
        return ['label' => $label, 'data' => $values, 'backgroundColor' => self::SERIES[$slot], 'hoverBackgroundColor' => self::SERIES[$slot], 'borderWidth' => 0, 'borderRadius' => 4, 'maxBarThickness' => 24];
    }

    /**
     * @param  list<string|int>  $values
     * @return array<string, mixed>
     */
    public static function line(string $label, array $values, int $slot = 0): array
    {
        return [
            'label' => $label, 'data' => $values, 'borderColor' => self::SERIES[$slot], 'backgroundColor' => self::SERIES[$slot], 'borderWidth' => 2,
            'pointRadius' => 4, 'pointHoverRadius' => 6, 'tension' => 0, 'fill' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $scale  Tambahan untuk sumbu nilai
     * @return array<string, mixed>
     */
    public static function options(bool $legend = true, array $scale = []): array
    {
        return [
            'maintainAspectRatio' => false,
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => ['legend' => ['display' => $legend, 'position' => 'top', 'align' => 'start']],
            'scales' => ['x' => ['grid' => ['display' => false]], 'y' => ['beginAtZero' => true, 'border' => ['display' => false], ...$scale]],
        ];
    }
}
