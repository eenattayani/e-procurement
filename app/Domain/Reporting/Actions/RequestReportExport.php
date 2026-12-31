<?php

namespace App\Domain\Reporting\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Enums\ExportStatus;
use App\Domain\Reporting\Jobs\GenerateReportExport;
use App\Domain\Reporting\Models\ReportExport;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Reporting\ReportRegistry;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\Settings;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Ekspor kecil langsung jadi. Ekspor besar masuk antrean dan pemohon diberi tahu saat selesai. */
class RequestReportExport extends Action
{
    private const int MAX_QUEUED = 3;

    public function __construct(private readonly ReportRegistry $registry, private readonly Settings $settings, private readonly BuildReportExport $build, private readonly FailReportExport $fail) {}

    /** @param array<string, mixed> $filters */
    public function execute(User $actor, string $report, ExportFormat $format, array $filters = []): ReportExport
    {
        $definition = $this->registry->find($report) ?? throw ValidationException::withMessages(['report' => __('Laporan tidak dikenal.')]);
        $filter = ReportFilter::fromArray($filters);
        // Menghitung baris lewat laporannya sendiri, sehingga hak dan status modul ikut diperiksa.
        $rows = $definition->summary($actor, $filter)->count();

        if ($rows > $format->maxRows()) {
            throw new BusinessRuleException($format === ExportFormat::Pdf
                ? __('Laporan ini berisi :rows baris, sedangkan PDF maksimal :max baris. Persempit saringan atau pakai Excel.', ['rows' => number_format($rows, 0, ',', '.'), 'max' => number_format($format->maxRows(), 0, ',', '.')])
                : __('Laporan ini terlalu besar. Persempit saringannya.'));
        }

        $isQueued = $rows > $format->directRows($this->settings->integer('reports.queue_threshold'));

        $export = $this->transact($actor, function () use ($actor, $report, $format, $filter, $isQueued): ReportExport {
            User::query()->whereKey($actor->id)->lockForUpdate()->first();

            if ($isQueued && ReportExport::query()->where(['user_id' => $actor->id, 'status' => ExportStatus::Queued])->count() >= self::MAX_QUEUED) {
                throw new BusinessRuleException(__('Masih ada :max ekspor yang sedang disiapkan. Tunggu sampai selesai.', ['max' => self::MAX_QUEUED]));
            }

            $export = (new ReportExport)->forceFill(['user_id' => $actor->id, 'report' => $report, 'format' => $format, 'filters' => $filter->toArray(), 'status' => ExportStatus::Queued]);
            $export->save();
            Audit::record('report.exported', $export, new: ['report' => $report, 'format' => $format->value, 'filters' => $filter->toArray()]);

            if ($isQueued) {
                GenerateReportExport::dispatch($export->id)->afterCommit();
            }

            return $export;
        });

        if ($isQueued) {
            return $export;
        }

        try {
            return $this->build->execute($export);
        } catch (Throwable $exception) {
            // Pemohon melihat galatnya di layar, jadi tidak perlu email. Tanpa ini ekspor tampak terus disiapkan.
            $this->fail->execute($export, $exception, notify: false);

            throw $exception;
        }
    }
}
