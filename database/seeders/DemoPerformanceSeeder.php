<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Performance\Actions\CreateVendorEvaluations;
use App\Domain\Performance\Actions\SaveVendorEvaluation;
use App\Domain\Performance\Actions\SubmitVendorEvaluation;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Performance\Models\VendorEvaluationScore;
use App\Domain\Performance\PerformanceMetrics;
use Database\Seeders\Concerns\BuildsDocuments;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder paling akhir, karena nilainya dihitung dari penerimaan yang sudah ada. */
class DemoPerformanceSeeder extends Seeder
{
    use BuildsDocuments;

    /** Nilai kriteria yang diisi petugas, per nomor urut vendor dalam satu periode. */
    private const array MANUAL_SCORES = [['85', '90', '88'], ['78', '82', '75'], ['90', '88', '92'], ['70', '75', '68'], ['82', '85', '80']];

    /** @param array<string, User> $users */
    public function run(array $users): void
    {
        $this->begin($users);
        $periods = array_values(array_filter(
            array_reverse(EvaluationPeriod::ended()),
            fn (EvaluationPeriod $period): bool => app(PerformanceMetrics::class)->vendors($period)->exists(),
        ));

        try {
            foreach ($periods as $index => $period) {
                $this->assess($period, isLatest: $index === count($periods) - 1);
            }
        } finally {
            $this->finish();
        }
    }

    /** Periode lama semuanya final. Pada periode terakhir satu penilaian menunggu persetujuan dan satu masih draft. */
    private function assess(EvaluationPeriod $period, bool $isLatest): void
    {
        $this->at($period, 5);
        $evaluations = app(CreateVendorEvaluations::class)->execute($this->users['officer'], ['period' => $period->key()]);

        foreach ($evaluations as $index => $evaluation) {
            if ($isLatest && $index === 1) {
                continue;
            }

            $this->at($period, 6);
            $this->fill($evaluation, $index);
            app(SubmitVendorEvaluation::class)->execute($this->users['officer'], $evaluation->refresh());

            if ($isLatest && $index === 0) {
                continue;
            }

            $this->at($period, 8);
            $this->approve($evaluation->refresh(), ['manager']);
        }
    }

    private function fill(VendorEvaluation $evaluation, int $index): void
    {
        $manual = 0;
        $scores = $evaluation->scores()->get()->toBase()->mapWithKeys(function (VendorEvaluationScore $row) use ($index, &$manual): array {
            $score = $row->suggested_score ?? self::MANUAL_SCORES[$index % count(self::MANUAL_SCORES)][$manual++ % 3];

            return [$row->id => ['score' => bcadd($score, '0', 2), 'note' => $row->note]];
        })->all();

        app(SaveVendorEvaluation::class)->execute($this->users['officer'], $evaluation, ['scores' => $scores, 'recommendation' => 'Pertahankan sebagai pemasok, pantau jadwal pengiriman (contoh).']);
    }

    /** Periode yang baru berakhir dinilai paling lambat sekarang. */
    private function at(EvaluationPeriod $period, int $daysAfter): void
    {
        $time = Date::instance($period->end())->addDays($daysAfter)->setTime(3, 0);

        Date::setTestNow($time->lessThan($this->now) ? $time : $this->now);
    }
}
