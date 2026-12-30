<?php

namespace App\Domain\Master;

use App\Domain\Master\Models\Holiday;
use App\Support\Settings\Settings;
use Illuminate\Support\Carbon;

/** Perhitungan hari kerja menurut zona waktu perusahaan. Sabtu, Minggu, dan hari libur di master tidak dihitung (K-15). */
class BusinessCalendar
{
    public function __construct(private readonly Settings $settings) {}

    /** Akhir hari kerja ke-n setelah tanggal ini. Hari kejadiannya sendiri tidak dihitung. */
    public function endOfBusinessDay(\DateTimeInterface $from, int $days): Carbon
    {
        $date = Carbon::instance($from)->timezone($this->settings->timezone())->startOfDay();
        $holidays = Holiday::query()->where('date', '>=', $date->toDateString())->pluck('date')->map(fn (\DateTimeInterface $holiday): string => $holiday->format('Y-m-d'))->flip();

        for ($counted = 0; $counted < $days;) {
            $date->addDay();
            $counted += $date->isWeekend() || $holidays->has($date->toDateString()) ? 0 : 1;
        }

        return $date->endOfDay()->startOfSecond()->utc();
    }
}
